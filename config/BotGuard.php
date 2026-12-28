<?php
/**
 * config/BotGuard.php
 * Protections anti-robots appelées par index.php avant chaque page (réglages : config/security.php) :
 *  1. blockAiBots()   : refuse (403) les robots d'IA qui annoncent leur nom (user-agent) ;
 *  2. robotsHeader()  : « X-Robots-Tag: noindex, nofollow » sur toutes les pages non publiques ;
 *  3. rateLimit()     : limitation de débit par adresse IP (429 + Retry-After au-delà de la limite).
 *
 * Limitation de débit : compteur par fenêtre de temps fixe, dans la table rate_limit (créée au
 * premier usage). L'adresse IP n'est jamais enregistrée en clair : seule son empreinte SHA-256 l'est.
 */
class BotGuard
{
    /** Plages d'adresses de Cloudflare (https://www.cloudflare.com/ips/) */
    private const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Pages appelées en JavaScript : un refus y est renvoyé en JSON */
    private const JSON_PAGES = ['etsi_api', 'family_unread'];

    private static ?array $config = null;

    private static function config(): array
    {
        if (self::$config === null) {
            $loaded = require __DIR__ . '/security.php';
            self::$config = is_array($loaded) ? $loaded : [];
        }
        return self::$config;
    }

    // ==============================================================
    // 1. Robots d'IA
    // ==============================================================

    /** Le user-agent annonce un robot d'IA de la liste */
    public static function isAiBot(?string $userAgent): bool
    {
        $userAgent = (string) $userAgent;
        if ($userAgent === '') {
            return false;
        }
        foreach (self::config()['ai_bots'] ?? [] as $bot) {
            if (stripos($userAgent, (string) $bot) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Refuse la requête (403) si elle vient d'un robot d'IA déclaré */
    public static function blockAiBots(): void
    {
        if (self::isAiBot($_SERVER['HTTP_USER_AGENT'] ?? null)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow');
            echo "403 - Automated AI crawlers are not allowed on this site. See /robots.txt\n";
            exit;
        }
    }

    // ==============================================================
    // 2. Indexation par les moteurs de recherche
    // ==============================================================

    /** Pages privées : demande aux moteurs de ne pas les indexer ni suivre leurs liens */
    public static function robotsHeader(string $page): void
    {
        if (!in_array($page, self::config()['indexable_pages'] ?? [], true)) {
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    // ==============================================================
    // 3. Limitation de débit par adresse IP
    // ==============================================================

    /** Adresse IP du visiteur (derrière Cloudflare : CF-Connecting-IP, seulement si la requête vient de Cloudflare) */
    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!empty(self::config()['trust_cloudflare']) && self::inRanges($remote, self::CLOUDFLARE_RANGES)) {
            $forwarded = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
                return $forwarded;
            }
        }
        return $remote;
    }

    /**
     * Compte la requête dans chaque limite qui la concerne ; au-delà d'une limite, répond 429 et arrête.
     * @param callable $translations renvoie les textes traduits (appelé seulement en cas de refus)
     */
    public static function rateLimit(PDO $db, string $page, string $method, callable $translations): void
    {
        $method = strtoupper($method);
        $ipHash = hash('sha256', 'labtrack-rate|' . self::clientIp());

        foreach (self::config()['rate_limits'] ?? [] as $bucket => $rule) {
            $pages = $rule['pages'] ?? [];
            $ruleMethod = strtoupper((string) ($rule['method'] ?? 'ANY'));
            if (!in_array('*', $pages, true) && !in_array($page, $pages, true)) {
                continue;
            }
            if ($ruleMethod !== 'ANY' && $ruleMethod !== $method) {
                continue;
            }
            $max = max(1, (int) ($rule['max'] ?? 60));
            $window = max(1, (int) ($rule['window'] ?? 60));
            $retryAfter = self::hit($db, (string) $bucket, $ipHash, $max, $window);
            if ($retryAfter > 0) {
                self::refuse($page, $retryAfter, $translations());
            }
        }
    }

    /** Ajoute une requête au compteur ; renvoie 0 si elle est permise, sinon les secondes à attendre */
    private static function hit(PDO $db, string $bucket, string $ipHash, int $max, int $window): int
    {
        $now = time();
        $start = intdiv($now, $window) * $window;
        $sql = 'INSERT INTO rate_limit (bucket, ip_hash, window_start, expires_at, hits)
                VALUES (:b, :ip, :ws, :exp, 1)
                ON DUPLICATE KEY UPDATE hits = hits + 1';
        $params = ['b' => $bucket, 'ip' => $ipHash, 'ws' => $start, 'exp' => $start + $window];
        try {
            $db->prepare($sql)->execute($params);
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') {   // autre erreur que « table absente » : ne bloque pas le site
                return 0;
            }
            self::createTable($db);
            $db->prepare($sql)->execute($params);
        }

        // Nettoyage de temps en temps : les fenêtres terminées ne servent plus
        if (random_int(1, 100) === 1) {
            $db->prepare('DELETE FROM rate_limit WHERE expires_at < :now')->execute(['now' => $now]);
        }

        $stmt = $db->prepare('SELECT hits FROM rate_limit WHERE bucket = :b AND ip_hash = :ip AND window_start = :ws');
        $stmt->execute(['b' => $bucket, 'ip' => $ipHash, 'ws' => $start]);
        $hits = (int) $stmt->fetchColumn();
        return $hits > $max ? max(1, $start + $window - $now) : 0;
    }

    private static function createTable(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS rate_limit (
                bucket       VARCHAR(40) NOT NULL,
                ip_hash      CHAR(64) NOT NULL,
                window_start INT UNSIGNED NOT NULL,
                expires_at   INT UNSIGNED NOT NULL,
                hits         INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (bucket, ip_hash, window_start),
                INDEX idx_rate_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** Réponse 429 : JSON pour les appels JavaScript, sinon une page courte dans la langue du visiteur */
    private static function refuse(string $page, int $retryAfter, array $t): void
    {
        $message = sprintf($t['err_rate_limited'] ?? 'Too many requests. Please wait %d seconds.', $retryAfter);
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');

        $wantsJson = in_array($page, self::JSON_PAGES, true)
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'code' => 'rate_limited', 'error' => $message,
                'retry_after' => $retryAfter, 'retryable' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $lang = in_array($_SESSION['langue'] ?? 'fr', ['fr', 'ar', 'en'], true) ? ($_SESSION['langue'] ?? 'fr') : 'fr';
        $esc = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="' . $lang . '" dir="' . ($lang === 'ar' ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
            . '<title>429 - LabTrack</title></head>'
            . '<body style="font-family:system-ui,sans-serif;background:#f4f9fc;color:#223a66;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0">'
            . '<main style="background:#fff;padding:2rem 2.5rem;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.08);max-width:480px;text-align:center">'
            . '<h1 style="margin-top:0;font-size:1.4rem">' . $esc($t['rate_limited_title'] ?? 'Too many requests') . '</h1>'
            . '<p>' . $esc($message) . '</p>'
            . '<p><a href="index.php?page=home" style="color:#e12454">' . $esc($t['rate_limited_back'] ?? 'Back to home') . '</a></p>'
            . '</main></body></html>';
        exit;
    }

    // ==============================================================
    // Outils
    // ==============================================================

    /** L'adresse appartient à l'une des plages CIDR (IPv4 ou IPv6) */
    private static function inRanges(string $ip, array $ranges): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($ranges as $range) {
            [$subnet, $bits] = explode('/', $range);
            $net = @inet_pton($subnet);
            if ($net === false || strlen($net) !== strlen($bin)) {
                continue;
            }
            $bits = (int) $bits;
            $bytes = intdiv($bits, 8);
            if (substr($bin, 0, $bytes) !== substr($net, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($bin[$bytes]) & $mask) === (ord($net[$bytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }
}
