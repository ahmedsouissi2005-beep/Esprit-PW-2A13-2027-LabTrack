<?php
/**
 * config/Captcha.php
 * Captcha Cloudflare Turnstile sur les pages de connexion et d'inscription.
 *
 * - Les clés sont lues dans config/captcha.local.php (modèle : config/captcha.example.php),
 *   jamais publié dans Git (.gitignore) ni servi par Apache (config/.htaccess).
 * - Sans ce fichier (ou avec des clés vides), le captcha est désactivé : le site fonctionne comme avant.
 * - Le jeton envoyé par le navigateur (champ cf-turnstile-response) est TOUJOURS vérifié par le
 *   serveur auprès de Cloudflare : un formulaire envoyé sans passer par le widget est refusé.
 */
class Captcha
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    public const SCRIPT_URL  = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    public const ORIGIN      = 'https://challenges.cloudflare.com';
    public const FIELD       = 'cf-turnstile-response';

    private static ?array $config = null;

    /** Réglages de config/captcha.local.php (tableau vide si le fichier n'existe pas) */
    private static function config(): array
    {
        if (self::$config === null) {
            $file = __DIR__ . '/captcha.local.php';
            $loaded = is_file($file) ? require $file : [];
            self::$config = is_array($loaded) ? $loaded : [];
        }
        return self::$config;
    }

    /** Captcha actif : les deux clés sont renseignées et l'extension curl est disponible */
    public static function isEnabled(): bool
    {
        return self::siteKey() !== '' && self::secretKey() !== '' && function_exists('curl_init');
    }

    /** Clé publique, écrite dans la page (data-sitekey) */
    public static function siteKey(): string
    {
        return trim((string) (self::config()['site_key'] ?? ''));
    }

    /** Clé secrète, utilisée uniquement côté serveur */
    private static function secretKey(): string
    {
        return trim((string) (self::config()['secret_key'] ?? ''));
    }

    /**
     * Vérifie le jeton auprès de Cloudflare.
     * Renvoie true si le captcha est désactivé, ou si Cloudflare confirme le jeton.
     * En cas d'erreur réseau, la vérification échoue (on ne laisse jamais passer sans réponse).
     */
    public static function verify(?string $token, ?string $ip = null): bool
    {
        if (!self::isEnabled()) {
            return true;
        }
        $token = trim((string) $token);
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        $fields = ['secret' => self::secretKey(), 'response' => $token];
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP)) {
            $fields['remoteip'] = $ip;
        }

        $ch = curl_init(self::VERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);

        if (!is_string($body)) {
            return false;
        }
        $result = json_decode($body, true);
        return is_array($result) && ($result['success'] ?? false) === true;
    }
}
