<?php
/**
 * What-If/backend/services/GeminiClient.php
 * Client de Google Gemini pour le module What-If (API REST generateContent, version v1beta).
 *
 *  - Appelé uniquement par le serveur : la clé part dans l'en-tête x-goog-api-key, jamais dans l'adresse
 *    ni vers le navigateur.
 *  - Conversation en plusieurs tours (rôles user / model) et consignes séparées (systemInstruction) ; un tour de
 *    l'utilisateur peut aussi porter un enregistrement audio (inlineData), pour la dictée de l'assistant.
 *  - Réponse JSON imposée par un schéma (responseMimeType + responseSchema).
 *  - Erreurs traduites en codes stables (GeminiException::$codeName) que l'interface explique.
 *  - Limites et pannes : nouvel essai avec une attente croissante (trop de demandes par minute ; 500 ou 503 sur
 *    le dernier modèle), modèle de secours sans attendre quand un modèle est saturé (500, 503), clé suivante
 *    quand le quota du jour d'une clé est épuisé ; aucun nouvel essai pour une demande refusée (400, 403).
 *    Au-delà du délai maximal, l'erreur « timeout » est renvoyée.
 *  - Quota du jour épuisé (offre gratuite) : le client du site (forServer) retient la paire modèle + clé jusqu'à
 *    la fin du délai donné par Google et ne l'essaie plus d'ici là ; seule une empreinte de la clé est écrite.
 */
require_once __DIR__ . '/GeminiConfig.php';

/**
 * Erreur de Gemini. Codes : not_configured, invalid_key, rate_limited, quota, unavailable, timeout, network,
 * blocked, bad_response, model_not_found, invalid_request, region.
 */
final class GeminiException extends RuntimeException
{
    public function __construct(
        public readonly string $codeName,
        public readonly int $retryAfter = 0,
        public readonly int $httpStatus = 0,
        string $detail = ''
    ) {
        parent::__construct('gemini: ' . $codeName . ($detail !== '' ? ' (' . $detail . ')' : ''));
    }
}

final class GeminiClient
{
    private const API_VERSION = 'v1beta';
    private const ATTEMPTS_PER_MODEL = 3;
    private const SHORT_WAIT_MAX = 8;      // secondes : une attente plus longue fait passer à la clé ou au modèle suivant
    private const PAUSE_MIN = 60;          // secondes : un quota épuisé pour moins longtemps n'est pas retenu
    private const PAUSE_MAX = 86400;
    private const BLOCKED_FINISH = ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT'];

    /** @param string|null $pauseFile fichier où retenir les quotas du jour épuisés (null : rien n'est retenu) */
    public function __construct(private GeminiConfig $config, private ?string $pauseFile = null)
    {
    }

    /** Client du site : réglages du serveur, quotas du jour épuisés retenus dans le dossier temporaire du système */
    public static function forServer(): self
    {
        return new self(GeminiConfig::load(), sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'whatif_gemini_pauses.json');
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    public function model(): string
    {
        return $this->config->model();
    }

    public function config(): GeminiConfig
    {
        return $this->config;
    }

    /**
     * Demande une réponse JSON conforme au schéma.
     *
     * @param array $turns   [['role' => 'user'|'model', 'text' => string], ...] ; le dernier tour vient de l'utilisateur
     *                       et peut porter 'audio' => ['mime' => 'audio/wav', 'data' => octets bruts]
     * @param array $schema  schéma de la réponse (format responseSchema : OBJECT, ARRAY, STRING, BOOLEAN...)
     * @param array $options maxOutputTokens (int), thinking (string|null), timeout (secondes par essai),
     *                       deadline (secondes pour l'ensemble des essais)
     * @return array{data: array, model: string, tokens: int}
     * @throws GeminiException
     */
    public function generateJson(string $system, array $turns, array $schema, array $options = []): array
    {
        if (!$this->config->isConfigured()) {
            throw new GeminiException('not_configured');
        }
        $turns = self::normalizeTurns($turns);
        if (!$turns || end($turns)['role'] !== 'user') {
            throw new GeminiException('invalid_request', 0, 0, 'the last turn must come from the user');
        }
        $deadline = microtime(true) + (float) ($options['deadline'] ?? 90);
        $maxTokens = (int) ($options['maxOutputTokens'] ?? $this->config->maxOutputTokens());
        $refusedKeys = [];
        $last = null;
        $plan = $this->plan();
        $modelsLeft = count($plan);

        foreach ($plan as $model => $modelKeys) {
            $modelsLeft--;
            $thinking = array_key_exists('thinking', $options) ? $options['thinking'] : $this->config->thinkingLevel();
            $keys = array_values(array_diff($modelKeys, $refusedKeys));
            $k = 0;
            $attempt = 0;
            $badAnswers = 0;
            while ($k < count($keys)) {
                $left = $deadline - microtime(true);
                if ($left < 2) {
                    throw $last ?? new GeminiException('timeout');
                }
                $attempt++;
                $timeout = (int) max(2, min((int) ($options['timeout'] ?? $this->config->timeout()), floor($left)));
                $response = $this->post($model, $keys[$k], $this->payload($system, $turns, $schema, $maxTokens, $thinking), $timeout);
                try {
                    if ($response['error'] !== null) {
                        throw new GeminiException($response['timeout'] ? 'timeout' : 'network', 0, 0, $response['error']);
                    }
                    if ($response['status'] === 200) {
                        $result = $this->read($response['body'], $model);
                        $this->pause($model, $keys[$k], 0);
                        return $result;
                    }
                    throw self::classify($response['status'], $response['body'], $response['retryAfter']);
                } catch (GeminiException $e) {
                    if ($e->codeName !== 'thinking') {
                        $last = $e;
                    }
                    switch ($e->codeName) {
                        case 'thinking':
                            // Ce modèle ne connaît pas ce réglage de réflexion : même demande, sans lui
                            if ($thinking === null) {
                                throw new GeminiException('invalid_request', 0, 400, 'thinking');
                            }
                            $thinking = null;
                            $attempt--;
                            continue 2;
                        case 'rate_limited':
                            if ($attempt < self::ATTEMPTS_PER_MODEL && $e->retryAfter <= self::SHORT_WAIT_MAX) {
                                $this->wait($e->retryAfter > 0 ? $e->retryAfter : self::backoff($attempt), $deadline);
                                continue 2;
                            }
                            $k++;
                            $attempt = 0;
                            continue 2;
                        case 'invalid_key':
                            $refusedKeys[] = $keys[$k];
                            if (count($refusedKeys) >= count($this->config->keys())) {
                                throw $e;   // toutes les clés sont refusées : inutile d'essayer un autre modèle
                            }
                            $k++;
                            $attempt = 0;
                            continue 2;
                        case 'quota':
                            $this->pause($model, $keys[$k], $e->retryAfter > 0 ? $e->retryAfter : 3600);
                            $k++;
                            $attempt = 0;
                            continue 2;
                        case 'unavailable':
                            if ($modelsLeft > 0) {
                                break 2;    // modèle saturé : le modèle de secours répond sans attendre
                            }
                            if ($attempt < self::ATTEMPTS_PER_MODEL) {
                                $this->wait(max($e->retryAfter, self::backoff($attempt)), $deadline);
                                continue 2;
                            }
                            break 2;
                        case 'network':
                            if ($attempt < self::ATTEMPTS_PER_MODEL) {
                                $this->wait(max($e->retryAfter, self::backoff($attempt)), $deadline);
                                continue 2;
                            }
                            break 2;    // modèle suivant
                        case 'bad_response':
                            if (++$badAnswers < 2) {
                                continue 2;
                            }
                            break 2;
                        case 'timeout':
                        case 'model_not_found':
                            break 2;
                        default:        // blocked, region, invalid_request : un nouvel essai donnerait la même réponse
                            throw $e;
                    }
                }
            }
        }
        throw $last ?? new GeminiException('unavailable');
    }

    /**
     * Modèles et clés à essayer, dans l'ordre, sans les paires dont le quota du jour est épuisé.
     * Si toutes le sont, toutes sont essayées : aucune demande n'est refusée sans avoir interrogé Gemini.
     * @return array<string, string[]>
     */
    private function plan(): array
    {
        $paused = $this->pauses();
        $all = $plan = [];
        foreach ($this->config->models() as $model) {
            $all[$model] = $this->config->keys();
            $keys = array_values(array_filter($all[$model], fn(string $key) => !isset($paused[$this->pauseId($model, $key)])));
            if ($keys) {
                $plan[$model] = $keys;
            }
        }
        return $plan ?: $all;
    }

    /** Pauses en cours : empreinte de (adresse, modèle, clé) => fin de la pause (timestamp) */
    private function pauses(): array
    {
        if ($this->pauseFile === null || !is_file($this->pauseFile)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($this->pauseFile), true);
        $now = time();
        return is_array($data) ? array_filter($data, fn($until) => is_int($until) && $until > $now) : [];
    }

    private function pauseId(string $model, string $key): string
    {
        return hash('sha256', $this->config->baseUrl() . '|' . $model . '|' . $key);
    }

    /** Retient un quota épuisé pour $seconds secondes, ou ($seconds = 0) oublie la pause d'une paire qui répond de nouveau */
    private function pause(string $model, string $key, int $seconds): void
    {
        if ($this->pauseFile === null || ($seconds > 0 && $seconds < self::PAUSE_MIN)) {
            return;
        }
        $pauses = $this->pauses();
        $id = $this->pauseId($model, $key);
        if ($seconds > 0) {
            $pauses[$id] = time() + min($seconds, self::PAUSE_MAX);
        } elseif (isset($pauses[$id])) {
            unset($pauses[$id]);
        } else {
            return;
        }
        @file_put_contents($this->pauseFile, json_encode($pauses), LOCK_EX);
    }

    /** Rôles user / model alternés, sans tour vide ; la conversation commence par l'utilisateur. L'audio éventuel suit son tour. */
    private static function normalizeTurns(array $turns): array
    {
        $out = [];
        foreach ($turns as $turn) {
            $role = in_array($turn['role'] ?? '', ['model', 'assistant'], true) ? 'model' : 'user';
            $text = trim((string) ($turn['text'] ?? ''));
            $audio = null;
            if ($role === 'user' && is_string($turn['audio']['data'] ?? null) && $turn['audio']['data'] !== '') {
                $audio = ['mime' => (string) ($turn['audio']['mime'] ?? 'audio/wav'), 'data' => $turn['audio']['data']];
            }
            if (($text === '' && $audio === null) || (!$out && $role === 'model')) {
                continue;
            }
            $last = array_key_last($out);
            if ($out && $out[$last]['role'] === $role) {
                $out[$last]['text'] = trim($out[$last]['text'] . "\n\n" . $text);
                $out[$last]['audio'] = $audio ?? $out[$last]['audio'];
            } else {
                $out[] = ['role' => $role, 'text' => $text, 'audio' => $audio];
            }
        }
        return $out;
    }

    /** Parties d'un tour : le texte, puis l'audio encodé en base64 (format inlineData de generateContent) */
    private static function parts(array $turn): array
    {
        $parts = $turn['text'] !== '' ? [['text' => $turn['text']]] : [];
        if ($turn['audio'] !== null) {
            $parts[] = ['inlineData' => ['mimeType' => $turn['audio']['mime'], 'data' => base64_encode($turn['audio']['data'])]];
        }
        return $parts;
    }

    private function payload(string $system, array $turns, array $schema, int $maxTokens, ?string $thinking): string
    {
        $generation = ['maxOutputTokens' => $maxTokens, 'responseMimeType' => 'application/json', 'responseSchema' => $schema];
        if ($thinking !== null) {
            $generation['thinkingConfig'] = ['thinkingLevel' => $thinking];
        }
        return json_encode([
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents'          => array_map(fn(array $turn) => ['role' => $turn['role'], 'parts' => self::parts($turn)], $turns),
            'generationConfig'  => $generation,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /** Réponse 200 : texte du premier candidat (sans les parties de réflexion), puis lecture du JSON */
    private function read(string $raw, string $model): array
    {
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            throw new GeminiException('bad_response', 0, 200, 'not json');
        }
        if (!empty($body['promptFeedback']['blockReason'])) {
            throw new GeminiException('blocked', 0, 200, (string) $body['promptFeedback']['blockReason']);
        }
        $candidate = $body['candidates'][0] ?? null;
        if (!is_array($candidate)) {
            throw new GeminiException('bad_response', 0, 200, 'no candidate');
        }
        $finish = (string) ($candidate['finishReason'] ?? '');
        if (in_array($finish, self::BLOCKED_FINISH, true)) {
            throw new GeminiException('blocked', 0, 200, $finish);
        }
        if ($finish === 'MAX_TOKENS') {
            throw new GeminiException('bad_response', 0, 200, 'truncated');
        }
        $text = '';
        foreach ((array) ($candidate['content']['parts'] ?? []) as $part) {
            if (empty($part['thought']) && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }
        $data = self::decodeJson($text);
        if ($data === null) {
            throw new GeminiException('bad_response', 0, 200, $finish !== '' && $finish !== 'STOP' ? $finish : 'invalid json');
        }
        return [
            'data'   => $data,
            'model'  => (string) ($body['modelVersion'] ?? $model),
            'tokens' => (int) ($body['usageMetadata']['totalTokenCount'] ?? 0),
        ];
    }

    /** Objet JSON d'un texte (parfois entouré d'un bloc ```json) */
    private static function decodeJson(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)));
        $data = json_decode($text, true);
        if (!is_array($data)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            $data = $start !== false && $end > $start ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        }
        return is_array($data) ? $data : null;
    }

    /** Réponse d'erreur de Gemini -> code stable (message de Google gardé pour le détail, jamais la clé) */
    private static function classify(int $status, string $raw, int $retryAfterHeader): GeminiException
    {
        $body = json_decode($raw, true);
        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];
        $message = (string) ($error['message'] ?? '');
        $reasons = [];
        $retry = $retryAfterHeader;
        $perDay = false;
        foreach ((array) ($error['details'] ?? []) as $detail) {
            $type = (string) ($detail['@type'] ?? '');
            if (str_ends_with($type, 'ErrorInfo')) {
                $reasons[] = (string) ($detail['reason'] ?? '');
            } elseif (str_ends_with($type, 'RetryInfo')) {
                $retry = max($retry, self::seconds((string) ($detail['retryDelay'] ?? '')));
            } elseif (str_ends_with($type, 'QuotaFailure')) {
                foreach ((array) ($detail['violations'] ?? []) as $violation) {
                    $perDay = $perDay || stripos((string) ($violation['quotaId'] ?? ''), 'PerDay') !== false;
                }
            }
        }
        $short = mb_substr($message, 0, 200);
        if ($status === 429) {
            return new GeminiException($perDay ? 'quota' : 'rate_limited', $retry, 429, $short);
        }
        if ($status === 401 || $status === 403 || in_array('API_KEY_INVALID', $reasons, true)
                || preg_match('/API key (not valid|expired)/i', $message)) {
            return new GeminiException('invalid_key', 0, $status, $short);
        }
        if ($status === 404) {
            return new GeminiException('model_not_found', 0, 404, $short);
        }
        if ($status === 400 && stripos($message, 'location is not supported') !== false) {
            return new GeminiException('region', 0, 400, $short);
        }
        if ($status === 400 && stripos($message, 'think') !== false) {
            return new GeminiException('thinking', 0, 400, $short);
        }
        if ($status === 400) {
            return new GeminiException('invalid_request', 0, 400, $short);
        }
        return new GeminiException('unavailable', $retry, $status, $short);   // 408, 500, 502, 503, 504...
    }

    /** « 37s » ou « 1.5s » -> secondes (arrondi au-dessus) */
    private static function seconds(string $delay): int
    {
        return preg_match('/^(\d+(?:\.\d+)?)s$/', trim($delay), $m) ? (int) ceil((float) $m[1]) : 0;
    }

    /** Attente avant un nouvel essai : 1 s, 2 s, 4 s... */
    private static function backoff(int $attempt): int
    {
        return min(8, 2 ** max(0, $attempt - 1));
    }

    /** Attend (avec un léger décalage aléatoire), sans dépasser le délai maximal de la demande */
    private function wait(int $seconds, float $deadline): void
    {
        $pause = min($seconds + random_int(0, 400) / 1000, $deadline - microtime(true) - 2);
        if ($pause > 0) {
            usleep((int) ($pause * 1_000_000));
        }
    }

    /** @return array{status: int, body: string, error: ?string, timeout: bool, retryAfter: int} */
    private function post(string $model, string $key, string $payload, int $timeout): array
    {
        $url = $this->config->baseUrl() . '/' . self::API_VERSION . '/models/' . rawurlencode($model) . ':generateContent';
        $retryAfter = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$retryAfter): int {
                if (preg_match('/^Retry-After:\s*(\d+)/i', $line, $m)) {
                    $retryAfter = (int) $m[1];
                }
                return strlen($line);
            },
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = $raw === false ? (curl_error($ch) ?: 'curl error ' . $errno) : null;
        curl_close($ch);
        return [
            'status'     => $status,
            'body'       => is_string($raw) ? $raw : '',
            'error'      => $error,
            'timeout'    => $errno === CURLE_OPERATION_TIMEDOUT,
            'retryAfter' => $retryAfter,
        ];
    }
}
