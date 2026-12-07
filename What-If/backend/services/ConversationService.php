<?php
/**
 * What-If/backend/services/ConversationService.php
 * Conversations de l'assistant What-If : un seul endroit pour les lire, les enregistrer et interroger Gemini.
 *
 *  - Chaque conversation appartient à un compte : toutes les requêtes filtrent sur user_id.
 *  - Mémoire : les derniers messages repartent vers Gemini comme une vraie conversation (rôles user / model),
 *    avec la liste des faits retenus (âge, traitements, scénario en cours...) que Gemini met à jour à chaque
 *    réponse : l'assistant ne redemande pas ce qui a déjà été dit, même dans une longue conversation.
 *  - Rien n'est enregistré si Gemini ne répond pas : le message reste dans la page, prêt à être renvoyé.
 *  - Limites par compte (par minute et sur 24 heures) et accord de l'utilisateur avant tout envoi à Google.
 *  - Jamais le nom, l'e-mail ni l'identifiant du compte dans ce qui part vers Gemini.
 *  - Journal des appels (etsi_ia_appel) : statut, modèle, durée, jetons ; jamais le texte des messages.
 *  - Dictée (transcribe) : l'enregistrement WAV est vérifié (format, durée, taille), envoyé à Gemini pour être transcrit
 *    dans la langue réellement parlée, puis oublié : il n'est jamais écrit sur le disque ni en base.
 */
require_once __DIR__ . '/GeminiClient.php';
require_once __DIR__ . '/AssistantPrompt.php';
require_once __DIR__ . '/../models/ConversationModel.php';
require_once __DIR__ . '/../models/MessageModel.php';

/**
 * Demande refusée avant tout appel à Gemini. Codes : empty, too_long, consent, not_found, user_rate, user_daily ;
 * dictée : audio_format, audio_empty, audio_too_long, voice_rate, voice_daily.
 */
final class AssistantException extends RuntimeException
{
    public function __construct(public readonly string $codeName, public readonly int $retryAfter = 0)
    {
        parent::__construct('assistant: ' . $codeName);
    }
}

final class ConversationService
{
    public const MESSAGE_MAX = 2000;        // caractères par message de l'utilisateur
    public const HISTORY = 20;              // derniers messages renvoyés à Gemini avec la mémoire
    public const LIST_MAX = 50;             // conversations affichées dans l'historique
    public const CONSENT_VERSION = 2;       // à augmenter si le texte de l'accord change (l'accord est redemandé) ; 2 : dictée vocale
    public const VOICE_SECONDS_MAX = 60;    // durée maximale d'une dictée
    public const VOICE_SECONDS_MIN = 0.4;   // en dessous : enregistrement vide
    public const VOICE_BYTES_MAX = 2200000; // 60 s de WAV mono 16 kHz 16 bits ≈ 1,9 Mo
    private const VOICE_PER_MINUTE = 8;     // dictées par compte et par minute
    private const VOICE_PER_DAY = 100;      // dictées réussies par compte sur 24 heures
    private const TIMEZONE = 'Africa/Tunis';
    private const ANSWER_MAX = 20000;
    private const TITLE_MAX = 80;
    private const FACT_MAX = 200;
    private const SUGGESTION_MAX = 140;
    private const TITLE_UPDATES = 6;        // le titre suit le sujet pendant les premiers échanges, puis reste stable

    public function __construct(private PDO $db, private GeminiClient $gemini)
    {
        self::ensureTables($db);
    }

    public function isConfigured(): bool
    {
        return $this->gemini->isConfigured();
    }

    public function gemini(): GeminiClient
    {
        return $this->gemini;
    }

    // ==============================================================
    // ACCORD DE L'UTILISATEUR
    // ==============================================================

    public function hasConsent(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT version FROM etsi_ia_accord WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn() >= self::CONSENT_VERSION;
    }

    public function giveConsent(int $userId): void
    {
        $this->db->prepare('INSERT INTO etsi_ia_accord (user_id, version) VALUES (:u, :v)
                            ON DUPLICATE KEY UPDATE version = VALUES(version), accepted_at = CURRENT_TIMESTAMP')
            ->execute(['u' => $userId, 'v' => self::CONSENT_VERSION]);
    }

    public function withdrawConsent(int $userId): void
    {
        $this->db->prepare('DELETE FROM etsi_ia_accord WHERE user_id = :u')->execute(['u' => $userId]);
    }

    // ==============================================================
    // LECTURE (toujours limitée au compte connecté)
    // ==============================================================

    /** @return ConversationModel[] du plus récent au plus ancien */
    public function conversations(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM etsi_ia_conversation WHERE user_id = :u ORDER BY updated_at DESC, id DESC LIMIT ' . self::LIST_MAX);
        $stmt->execute(['u' => $userId]);
        return array_map([ConversationModel::class, 'fromArray'], $stmt->fetchAll());
    }

    public function find(int $userId, int $id): ?ConversationModel
    {
        $stmt = $this->db->prepare('SELECT * FROM etsi_ia_conversation WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        $row = $stmt->fetch();
        return $row ? ConversationModel::fromArray($row) : null;
    }

    /** @return MessageModel[] du plus ancien au plus récent */
    public function messages(ConversationModel $conversation): array
    {
        $stmt = $this->db->prepare('SELECT * FROM etsi_ia_message WHERE conversation_id = :c ORDER BY id');
        $stmt->execute(['c' => $conversation->getId()]);
        return array_map([MessageModel::class, 'fromArray'], $stmt->fetchAll());
    }

    public function delete(int $userId, int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM etsi_ia_conversation WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return $stmt->rowCount() > 0;
    }

    // ==============================================================
    // ENVOI D'UN MESSAGE
    // ==============================================================

    /**
     * Envoie le message à Gemini avec l'historique et la mémoire de la conversation, puis enregistre
     * la question et la réponse. $conversationId = 0 : nouvelle conversation.
     *
     * @return array{conversation: ConversationModel, user: MessageModel, assistant: MessageModel}
     * @throws AssistantException|GeminiException
     */
    public function send(int $userId, int $conversationId, string $text, string $lang): array
    {
        $text = self::clean($text);
        if ($text === '') {
            throw new AssistantException('empty');
        }
        if (mb_strlen($text) > self::MESSAGE_MAX) {
            throw new AssistantException('too_long');
        }
        if (!$this->gemini->isConfigured()) {
            throw new GeminiException('not_configured');
        }
        if (!$this->hasConsent($userId)) {
            throw new AssistantException('consent');
        }
        $conversation = null;
        if ($conversationId > 0) {
            $conversation = $this->find($userId, $conversationId) ?? throw new AssistantException('not_found');
        }
        $this->checkLimits($userId);

        $history = $conversation ? $this->messages($conversation) : [];
        $turns = [];
        foreach (array_slice($history, -self::HISTORY) as $m) {
            $turns[] = ['role' => $m->getRole() === 'assistant' ? 'model' : 'user', 'text' => $m->getContenu()];
        }
        $turns[] = ['role' => 'user', 'text' => $text];
        // Réponse dans la langue choisie par l'utilisateur (langue de l'interface), quelle que soit celle du message
        $system = AssistantPrompt::system($lang, $conversation ? $conversation->getMemoire() : [], $this->today(), $lang);

        $started = microtime(true);
        try {
            $result = $this->gemini->generateJson($system, $turns, AssistantPrompt::schema(), ['deadline' => 100]);
            $answer = self::cleanAnswer($result['data']);
        } catch (GeminiException $e) {
            self::logCall($this->db, $userId, 'assistant', $e->codeName, '', $started, 0);
            throw $e;
        }
        self::logCall($this->db, $userId, 'assistant', 'ok', $result['model'], $started, $result['tokens']);
        return $this->save($userId, $conversation, count($history), $text, $answer, $result['model']);
    }

    // ==============================================================
    // DICTÉE VOCALE
    // ==============================================================

    /**
     * Transcrit une dictée (WAV PCM) dans la langue réellement parlée, sans la traduire.
     * L'enregistrement reste en mémoire le temps de l'appel à Gemini : il n'est ni enregistré ni journalisé.
     *
     * @return array{text: string, langue: string} langue : fr, en, ar ou other (langue non reconnue)
     * @throws AssistantException|GeminiException
     */
    public function transcribe(int $userId, string $wav): array
    {
        if ($wav === '') {
            throw new AssistantException('audio_empty');
        }
        if (strlen($wav) > self::VOICE_BYTES_MAX + 1024) {
            throw new AssistantException('audio_too_long');
        }
        $seconds = self::wavSeconds($wav) ?? throw new AssistantException('audio_format');
        if ($seconds < self::VOICE_SECONDS_MIN) {
            throw new AssistantException('audio_empty');
        }
        if ($seconds > self::VOICE_SECONDS_MAX + 1) {
            throw new AssistantException('audio_too_long');
        }
        if (!$this->gemini->isConfigured()) {
            throw new GeminiException('not_configured');
        }
        if (!$this->hasConsent($userId)) {
            throw new AssistantException('consent');
        }
        $this->checkLimits($userId, 'voix');

        $started = microtime(true);
        try {
            $result = $this->gemini->generateJson(
                AssistantPrompt::transcriptionSystem(),
                [['role' => 'user', 'text' => 'Transcribe this voice message.', 'audio' => ['mime' => 'audio/wav', 'data' => $wav]]],
                AssistantPrompt::transcriptionSchema(),
                ['deadline' => 45, 'timeout' => 30, 'maxOutputTokens' => 2048, 'thinking' => 'low']
            );
        } catch (GeminiException $e) {
            self::logCall($this->db, $userId, 'voix', $e->codeName, '', $started, 0);
            throw $e;
        }
        $text = mb_substr(self::clean(is_string($result['data']['transcription'] ?? null) ? $result['data']['transcription'] : ''), 0, self::MESSAGE_MAX);
        $langue = is_string($result['data']['langue'] ?? null) ? $result['data']['langue'] : '';
        $status = $text === '' || $langue === 'none' ? 'audio_empty' : 'ok';
        self::logCall($this->db, $userId, 'voix', $status, $result['model'], $started, $result['tokens']);
        if ($status !== 'ok') {
            throw new AssistantException('audio_empty');
        }
        if (!in_array($langue, ['fr', 'en', 'ar', 'other'], true)) {
            $langue = AssistantPrompt::language($text) ?? 'other';   // valeur inattendue : déduite du texte
        }
        return ['text' => $text, 'langue' => $langue];
    }

    /** Durée en secondes d'un fichier WAV PCM 16 bits (1 ou 2 canaux, 8 à 48 kHz), null si ce n'en est pas un */
    public static function wavSeconds(string $wav): ?float
    {
        if (strlen($wav) < 44 || substr($wav, 0, 4) !== 'RIFF' || substr($wav, 8, 4) !== 'WAVE') {
            return null;
        }
        $pos = 12;
        $format = null;
        while ($pos + 8 <= strlen($wav)) {
            $id = substr($wav, $pos, 4);
            $size = unpack('V', substr($wav, $pos + 4, 4))[1];
            if ($id === 'fmt ' && $size >= 16) {
                $format = unpack('vcode/vchannels/Vrate/VbyteRate/vblock/vbits', substr($wav, $pos + 8, 16));
            } elseif ($id === 'data') {
                if (!$format || $format['code'] !== 1 || $format['bits'] !== 16 || !in_array($format['channels'], [1, 2], true)
                        || $format['rate'] < 8000 || $format['rate'] > 48000 || $format['byteRate'] !== $format['rate'] * $format['channels'] * 2) {
                    return null;
                }
                return min($size, strlen($wav) - $pos - 8) / $format['byteRate'];
            }
            $pos += 8 + $size + ($size % 2);
        }
        return null;
    }

    /**
     * Limites par compte : appels par minute et appels réussis sur 24 heures, pour un type d'appel.
     * Assistant (user_rate, user_daily) : réglables dans What-If/.env ; dictée (voice_rate, voice_daily) : constantes ci-dessus.
     */
    private function checkLimits(int $userId, string $type = 'assistant'): void
    {
        $voice = $type === 'voix';
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(created_at >= NOW() - INTERVAL 1 MINUTE), 0) AS minute_n,
                    COALESCE(SUM(statut = 'ok'), 0) AS day_n,
                    TIMESTAMPDIFF(SECOND, NOW() - INTERVAL 1 MINUTE, MIN(CASE WHEN created_at >= NOW() - INTERVAL 1 MINUTE THEN created_at END)) AS minute_wait,
                    TIMESTAMPDIFF(SECOND, NOW() - INTERVAL 1 DAY, MIN(CASE WHEN statut = 'ok' THEN created_at END)) AS day_wait
             FROM etsi_ia_appel WHERE user_id = :u AND type = :t AND created_at >= NOW() - INTERVAL 1 DAY"
        );
        $stmt->execute(['u' => $userId, 't' => $type]);
        $row = $stmt->fetch();
        $config = $this->gemini->config();
        if ((int) $row['minute_n'] >= ($voice ? self::VOICE_PER_MINUTE : $config->perMinute())) {
            throw new AssistantException($voice ? 'voice_rate' : 'user_rate', max(1, (int) $row['minute_wait'] + 1));
        }
        if ((int) $row['day_n'] >= ($voice ? self::VOICE_PER_DAY : $config->perDay())) {
            throw new AssistantException($voice ? 'voice_daily' : 'user_daily', max(60, (int) $row['day_wait'] + 1));
        }
    }

    /**
     * Réponse de Gemini vérifiée : texte non vide et mis en forme (titres sur leur propre ligne, dans la langue de la
     * réponse), listes courtes, aucune balise dans le titre et les listes, rien d'égaré après le « ? » d'une suggestion,
     * aucun mot écrit dans une écriture que l'assistant n'utilise pas.
     */
    private static function cleanAnswer(array $data): array
    {
        $reply = trim(self::withoutStrayScripts((string) (is_string($data['reponse'] ?? null) ? $data['reponse'] : '')));
        if ($reply === '') {
            throw new GeminiException('bad_response', 0, 200, 'empty reply');
        }
        $line = fn($value, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ',
            self::withoutStrayScripts(strip_tags(is_scalar($value) ? (string) $value : '')))), 0, $max);
        $list = function ($items, int $count, int $max) use ($line): array {
            $out = [];
            foreach (is_array($items) ? $items : [] as $item) {
                $item = preg_replace('/([?؟])[ \t]+[\p{L}\p{N}]{1,2}$/u', '$1', $line($item, $max)) ?? '';
                if ($item !== '' && !in_array($item, $out, true)) {
                    $out[] = $item;
                }
            }
            return array_slice($out, 0, $count);
        };
        return [
            'reponse'     => mb_substr(AssistantPrompt::tidy($reply), 0, self::ANSWER_MAX),
            'urgence'     => filter_var($data['urgence'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'titre'       => $line($data['titre'] ?? '', self::TITLE_MAX),
            'memoire'     => $list($data['memoire'] ?? [], AssistantPrompt::MEMORY_MAX, self::FACT_MAX),
            'suggestions' => $list($data['suggestions'] ?? [], AssistantPrompt::SUGGESTIONS_MAX, self::SUGGESTION_MAX),
        ];
    }

    /**
     * Retire les mots écrits dans une écriture autre que latine, arabe ou grecque (« β », « µ » restent) : le modèle
     * glisse parfois un mot d'une autre langue (un mot hébreu a été relevé dans une suggestion en arabe).
     */
    private static function withoutStrayScripts(string $text): string
    {
        return preg_replace('/[ \t]?\S*(?:(?!\p{Latin}|\p{Arabic}|\p{Greek}|\p{Common}|\p{Inherited})\p{L})\S*/u', '', $text) ?? $text;
    }

    /** Enregistre la question et la réponse (et crée la conversation si besoin), en une seule transaction */
    private function save(int $userId, ?ConversationModel $conversation, int $previous, string $text, array $answer, string $model): array
    {
        $memory = json_encode($answer['memoire'], JSON_UNESCAPED_UNICODE);
        $this->db->beginTransaction();
        try {
            if ($conversation === null) {
                $this->db->prepare('INSERT INTO etsi_ia_conversation (user_id, titre, memoire, urgence) VALUES (:u, :t, :m, :g)')
                    ->execute(['u' => $userId, 't' => $answer['titre'] !== '' ? $answer['titre'] : self::titleFrom($text),
                               'm' => $memory, 'g' => $answer['urgence'] ? 1 : 0]);
                $id = (int) $this->db->lastInsertId();
            } else {
                $id = $conversation->getId();
                $title = $answer['titre'] !== '' && $previous < self::TITLE_UPDATES ? $answer['titre'] : $conversation->getTitre();
                $this->db->prepare('UPDATE etsi_ia_conversation SET titre = :t, memoire = :m, urgence = GREATEST(urgence, :g),
                                    updated_at = CURRENT_TIMESTAMP WHERE id = :id AND user_id = :u')
                    ->execute(['t' => $title, 'm' => $memory, 'g' => $answer['urgence'] ? 1 : 0, 'id' => $id, 'u' => $userId]);
            }
            $user = new MessageModel();
            $user->setRole('user');
            $user->setContenu($text);
            $assistant = new MessageModel();
            $assistant->setRole('assistant');
            $assistant->setContenu($answer['reponse']);
            $assistant->setUrgence($answer['urgence']);
            $assistant->setSuggestions($answer['suggestions']);
            $assistant->setModele($model);
            $insert = $this->db->prepare('INSERT INTO etsi_ia_message (conversation_id, role, contenu, meta) VALUES (:c, :r, :t, :m)');
            foreach ([$user, $assistant] as $message) {
                $insert->execute(['c' => $id, 'r' => $message->getRole(), 't' => $message->getContenu(), 'm' => $message->metaJson()]);
                $message->setId((int) $this->db->lastInsertId());
                $message->setConversationId($id);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['conversation' => $this->find($userId, $id), 'user' => $user, 'assistant' => $assistant];
    }

    // ==============================================================
    // OUTILS
    // ==============================================================

    /** Texte reçu : UTF-8 valide, sans caractère de contrôle, fins de ligne unifiées, pas plus d'une ligne vide */
    public static function clean(string $text): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}\x{FEFF}]/u', '', $text) ?? '';
        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? '');
    }

    /** Titre de secours : début du premier message */
    private static function titleFrom(string $text): string
    {
        $first = trim(strtok($text, "\n") ?: $text);
        return mb_strlen($first) > 60 ? rtrim(mb_substr($first, 0, 57)) . '…' : $first;
    }

    private function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /**
     * Note un appel à Gemini (assistant, programme ou dictée vocale) : statut (ok ou code d'erreur), modèle, durée, jetons.
     * Sert aux limites par compte et aux statistiques du backoffice ; le contenu des messages n'y figure jamais.
     */
    public static function logCall(PDO $db, int $userId, string $type, string $status, string $model, float $started, int $tokens): void
    {
        $db->prepare('INSERT INTO etsi_ia_appel (user_id, type, statut, modele, duree_ms, jetons) VALUES (:u, :t, :s, :m, :d, :j)')
            ->execute(['u' => $userId, 't' => $type, 's' => mb_substr($status, 0, 20), 'm' => mb_substr($model, 0, 60),
                       'd' => (int) round((microtime(true) - $started) * 1000), 'j' => max(0, $tokens)]);
    }

    /** Appels réussis d'un compte pendant les dernières 24 heures, pour un type (assistant ou programme) */
    public static function callsToday(PDO $db, int $userId, string $type): int
    {
        $stmt = $db->prepare("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u AND type = :t AND statut = 'ok' AND created_at >= NOW() - INTERVAL 1 DAY");
        $stmt->execute(['u' => $userId, 't' => $type]);
        return (int) $stmt->fetchColumn();
    }

    /** Chiffres globaux pour le backoffice (jamais le contenu des conversations) */
    public static function stats(PDO $db): array
    {
        self::ensureTables($db);
        $count = fn(string $sql): int => (int) $db->query($sql)->fetchColumn();
        $errors = [];
        foreach ($db->query("SELECT statut, COUNT(*) n FROM etsi_ia_appel WHERE statut <> 'ok' AND created_at >= NOW() - INTERVAL 1 DAY GROUP BY statut ORDER BY n DESC")->fetchAll() as $row) {
            $errors[$row['statut']] = (int) $row['n'];
        }
        return [
            'conversations' => $count('SELECT COUNT(*) FROM etsi_ia_conversation'),
            'users'         => $count('SELECT COUNT(DISTINCT user_id) FROM etsi_ia_conversation'),
            'questions'     => $count("SELECT COUNT(*) FROM etsi_ia_message WHERE role = 'user'"),
            'urgences'      => $count('SELECT COUNT(*) FROM etsi_ia_conversation WHERE urgence = 1'),
            'calls_24h'     => $count('SELECT COUNT(*) FROM etsi_ia_appel WHERE created_at >= NOW() - INTERVAL 1 DAY'),
            'ok_24h'        => $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE statut = 'ok' AND created_at >= NOW() - INTERVAL 1 DAY"),
            'avg_ms'        => $count("SELECT COALESCE(ROUND(AVG(duree_ms)), 0) FROM etsi_ia_appel WHERE statut = 'ok' AND type = 'assistant' AND created_at >= NOW() - INTERVAL 7 DAY"),
            'errors_24h'    => $errors,
        ];
    }

    /** Tables de l'assistant (même schéma dans What-If/database/schema.sql), créées au premier usage */
    public static function ensureTables(PDO $db): void
    {
        if (!empty($_SESSION['etsi_ia_tables_v2'])) {
            return;
        }
        $db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_ia_conversation (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                titre VARCHAR(80) NOT NULL DEFAULT '',
                memoire TEXT NULL,
                urgence TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_ia_conv_user (user_id, updated_at),
                CONSTRAINT fk_ia_conv_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_ia_message (
                id INT AUTO_INCREMENT PRIMARY KEY,
                conversation_id INT NOT NULL,
                role ENUM('user','assistant') NOT NULL,
                contenu MEDIUMTEXT NOT NULL,
                meta TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_ia_msg_conv (conversation_id, id),
                CONSTRAINT fk_ia_msg_conv FOREIGN KEY (conversation_id) REFERENCES etsi_ia_conversation(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_ia_appel (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                type ENUM('assistant','programme','voix') NOT NULL,
                statut VARCHAR(20) NOT NULL,
                modele VARCHAR(60) NOT NULL DEFAULT '',
                duree_ms INT UNSIGNED NOT NULL DEFAULT 0,
                jetons INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_ia_appel_user (user_id, type, created_at),
                KEY idx_ia_appel_date (created_at),
                CONSTRAINT fk_ia_appel_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_ia_accord (
                user_id INT PRIMARY KEY,
                version SMALLINT UNSIGNED NOT NULL,
                accepted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_ia_accord_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        // Tables créées avant la dictée vocale : le type « voix » est ajouté au journal des appels
        $db->exec("ALTER TABLE etsi_ia_appel MODIFY type ENUM('assistant','programme','voix') NOT NULL");
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['etsi_ia_tables_v2'] = true;
        }
    }
}
