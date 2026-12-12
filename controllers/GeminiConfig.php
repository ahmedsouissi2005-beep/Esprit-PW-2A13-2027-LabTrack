<?php
/**
 * controllers/GeminiConfig.php
 * Réglages de Google Gemini pour le module What-If (assistant et préparation des programmes).
 *
 * Aucune clé n'est écrite dans le code. Chaque réglage est lu, dans cet ordre :
 *  1. la variable d'environnement du serveur (ex. : GEMINI_API_KEY définie pour Apache) ;
 *  2. le fichier config/etsi.env (modèle : config/etsi.env.example), jamais publié dans Git (.gitignore)
 *     ni servi par Apache (config/.htaccess) ;
 *  3. pour la clé seulement : la configuration IA commune de LabTrack (config/ai.local.php), si elle existe.
 *
 * Plusieurs clés : GEMINI_API_KEY="cle1,cle2" (la suivante sert quand le quota du jour d'une clé est épuisé).
 * Changer de modèle : GEMINI_MODEL, et GEMINI_FALLBACK_MODELS pour les modèles de secours (séparés par des virgules).
 */
final class GeminiConfig
{
    /** Valeurs par défaut (modifiables par variable d'environnement ou config/etsi.env) */
    public const DEFAULTS = [
        // Seul modèle mesuré qui transcrit la dictée (gemini-flash-latest ne répondait plus à l'audio en 45 s)
        'GEMINI_MODEL'             => 'gemini-3-flash-preview',
        'GEMINI_FALLBACK_MODELS'   => 'gemini-3.1-flash-lite,gemini-flash-lite-latest',  // essayés si le premier est saturé ou épuisé
        'GEMINI_THINKING_LEVEL'    => 'low',                       // minimal, low, medium, high ou off
        'GEMINI_TIMEOUT'           => '45',                        // secondes par essai
        'GEMINI_MAX_OUTPUT_TOKENS' => '8192',
        'GEMINI_BASE_URL'          => 'https://generativelanguage.googleapis.com',
        'WHATIF_MAX_PER_MINUTE'    => '5',                         // messages par compte et par minute
        'WHATIF_MAX_PER_DAY'       => '60',                        // messages par compte sur 24 heures
    ];

    private const OFFICIAL_HOST = 'generativelanguage.googleapis.com';
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];   // serveur simulé des tests uniquement

    /** @var string[] */
    private array $keys;

    /**
     * @param array<string, string> $values réglages déjà lus (noms de DEFAULTS)
     * @param string[]              $keys   clés API, dans l'ordre d'essai
     */
    public function __construct(private array $values = [], array $keys = [])
    {
        $this->keys = array_values(array_unique(array_filter(array_map('trim', $keys), fn($k) => $k !== '')));
    }

    /** Réglages du serveur : environnement, puis config/etsi.env, puis clé commune de LabTrack */
    public static function load(): self
    {
        $file = self::readEnvFile(LABTRACK_PATH . '/config/etsi.env');
        $values = [];
        foreach (array_merge(['GEMINI_API_KEY'], array_keys(self::DEFAULTS)) as $name) {
            $env = self::environment($name);
            if ($env !== '') {
                $values[$name] = $env;
            } elseif (($file[$name] ?? '') !== '') {
                $values[$name] = $file[$name];
            }
        }
        $keys = self::split($values['GEMINI_API_KEY'] ?? '');
        unset($values['GEMINI_API_KEY']);
        return new self($values, $keys ?: self::sharedKeys());
    }

    /** @return string[] */
    public function keys(): array
    {
        return $this->keys;
    }

    /** Une clé est disponible et l'extension curl de PHP est chargée */
    public function isConfigured(): bool
    {
        return $this->keys !== [] && function_exists('curl_init');
    }

    public function model(): string
    {
        return self::modelName($this->get('GEMINI_MODEL')) ?? self::DEFAULTS['GEMINI_MODEL'];
    }

    /** Modèle principal puis modèles de secours, sans doublon */
    public function models(): array
    {
        $fallbacks = array_filter(array_map([self::class, 'modelName'], self::split($this->get('GEMINI_FALLBACK_MODELS'))));
        return array_values(array_unique(array_merge([$this->model()], $fallbacks)));
    }

    /** Niveau de réflexion envoyé au modèle, ou null pour ne pas en envoyer (off) */
    public function thinkingLevel(): ?string
    {
        $level = strtolower($this->get('GEMINI_THINKING_LEVEL'));
        return in_array($level, ['minimal', 'low', 'medium', 'high'], true) ? $level : null;
    }

    public function timeout(): int
    {
        return $this->int('GEMINI_TIMEOUT', 5, 300);
    }

    public function maxOutputTokens(): int
    {
        return $this->int('GEMINI_MAX_OUTPUT_TOKENS', 512, 65536);
    }

    public function perMinute(): int
    {
        return $this->int('WHATIF_MAX_PER_MINUTE', 1, 60);
    }

    public function perDay(): int
    {
        return $this->int('WHATIF_MAX_PER_DAY', 1, 5000);
    }

    /** Adresse de l'API : celle de Google, ou un serveur local (tests) ; toute autre adresse est ignorée */
    public function baseUrl(): string
    {
        $url = rtrim($this->get('GEMINI_BASE_URL'), '/');
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $official = $scheme === 'https' && $host === self::OFFICIAL_HOST && !isset($parts['path']);
        $local = in_array($scheme, ['http', 'https'], true) && in_array($host, self::LOCAL_HOSTS, true) && !isset($parts['path']);
        return $official || $local ? $url : self::DEFAULTS['GEMINI_BASE_URL'];
    }

    private function get(string $name): string
    {
        return trim((string) ($this->values[$name] ?? self::DEFAULTS[$name] ?? ''));
    }

    private function int(string $name, int $min, int $max): int
    {
        $value = $this->get($name);
        $n = ctype_digit($value) ? (int) $value : (int) self::DEFAULTS[$name];
        return max($min, min($max, $n));
    }

    /** Nom de modèle accepté (« models/gemini-x » ou « gemini-x »), ou null */
    private static function modelName(string $name): ?string
    {
        $name = preg_replace('#^models/#', '', trim($name));
        return preg_match('/^[a-z0-9][a-z0-9.\-]{1,62}$/', (string) $name) ? $name : null;
    }

    /** @return string[] */
    private static function split(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list)), fn($x) => $x !== ''));
    }

    /** Variable d'environnement du serveur (SetEnv d'Apache ou variable du système) */
    private static function environment(string $name): string
    {
        foreach ([getenv($name), $_SERVER[$name] ?? null, $_ENV[$name] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }
        return '';
    }

    /**
     * Fichier .env : lignes NOM=valeur, commentaires (#) et lignes vides ignorés, guillemets retirés.
     * @return array<string, string>
     */
    private static function readEnvFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }
        $values = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (!preg_match('/^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
                continue;
            }
            $value = $m[2];
            if (preg_match('/^"(.*)"$|^\'(.*)\'$/', $value, $q)) {
                $value = $q[1] !== '' ? $q[1] : ($q[2] ?? '');
            } else {
                $value = trim(preg_replace('/\s+#.*$/', '', $value));   // commentaire en fin de ligne
            }
            $values[$m[1]] = $value;
        }
        return $values;
    }

    /** Clés de la configuration IA commune de LabTrack (config/ai.local.php), si ce fichier existe */
    private static function sharedKeys(): array
    {
        $file = LABTRACK_PATH . '/config/ai.local.php';
        if (!is_file($file)) {
            return [];
        }
        $config = (static fn(string $f) => require $f)($file);
        if (!is_array($config)) {
            return [];
        }
        $keys = self::split(is_string($config['api_key'] ?? null) ? $config['api_key'] : '');
        foreach ((array) ($config['api_keys'] ?? []) as $key) {
            if (is_string($key)) {
                $keys = array_merge($keys, self::split($key));
            }
        }
        return $keys;
    }
}
