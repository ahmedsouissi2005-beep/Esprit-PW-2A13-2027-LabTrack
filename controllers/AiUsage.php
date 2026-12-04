<?php
/**
 * controllers/AiUsage.php
 * Règles communes de l'assistant IA pour tous les modules (Analyses, Rappels, Dossier, Famille) :
 *   - une seule limite : AI_DAILY_LIMIT demandes par compte et par jour, tous modules confondus ;
 *   - chaque appel est noté dans ia_appel (type, réussi ou non) ;
 *   - accord du patient (case cochée) à chaque envoi ;
 *   - une seule instance d'AiAssistant (Google Gemini, offre gratuite).
 */
require_once __DIR__ . '/AiAssistant.php';

class AiUsage
{
    public const AI_DAILY_LIMIT = 20;

    private static ?AiAssistant $ai = null;

    public static function ai(): AiAssistant
    {
        return self::$ai ??= new AiAssistant();
    }

    public static function enabled(): bool
    {
        return self::ai()->isEnabled();
    }

    /** Table du journal des appels (aussi créée par le module Analyses) ; type élargi pour les autres modules */
    public static function ensureTable(PDO $db): void
    {
        if (!empty($_SESSION['ia_appel_v2'])) {
            return;
        }
        $db->exec("CREATE TABLE IF NOT EXISTS ia_appel (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NULL,
    type       VARCHAR(20) NOT NULL,
    reussi     TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_appel_user (user_id, created_at),
    CONSTRAINT fk_appel_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Ancienne version : ENUM('lecture','explication','question') -> texte, pour les nouveaux types
        $type = (string) $db->query("SELECT data_type FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'ia_appel' AND column_name = 'type'")->fetchColumn();
        if (strtolower($type) === 'enum') {
            $db->exec('ALTER TABLE ia_appel MODIFY type VARCHAR(20) NOT NULL');
        }
        $_SESSION['ia_appel_v2'] = true;
    }

    /** Demandes encore possibles aujourd'hui pour ce compte */
    public static function left(PDO $db, int $userId): int
    {
        self::ensureTable($db);
        $stmt = $db->prepare('SELECT COUNT(*) FROM ia_appel WHERE user_id = :u AND created_at >= CURDATE()');
        $stmt->execute(['u' => $userId]);
        return max(0, self::AI_DAILY_LIMIT - (int) $stmt->fetchColumn());
    }

    public static function log(PDO $db, int $userId, string $type, bool $ok): void
    {
        self::ensureTable($db);
        $db->prepare('INSERT INTO ia_appel (user_id, type, reussi) VALUES (:u, :t, :r)')
            ->execute(['u' => $userId, 't' => mb_substr($type, 0, 20), 'r' => (int) $ok]);
    }

    /**
     * Vérifications avant un appel : IA activée, case d'accord cochée, limite du jour.
     * Renvoie null si tout va bien, sinon le message à montrer (déjà traduit).
     */
    public static function precheck(PDO $db, int $userId, array $post, array $t): ?string
    {
        if (!self::enabled()) {
            return $t['an_ai_err_off'];
        }
        if (empty($post['ai_consent'])) {
            return $t['an_ai_err_consent'];
        }
        if (self::left($db, $userId) <= 0) {
            return $t['an_ai_err_limit_short'];
        }
        return null;
    }

    /** Message d'erreur traduit pour une AiException */
    public static function errorMessage(AiException $e, array $t): string
    {
        return $t[$e->getMessage()] ?? $t['an_ai_err_failed'];
    }

    /** Date du jour et jour de la semaine, pour que l'IA comprenne "demain", "jeudi"... */
    public static function todayContext(): string
    {
        $days = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
        return "Aujourd'hui : " . date('Y-m-d') . ' (' . $days[(int) date('N') - 1] . '), heure ' . date('H:i') . '.';
    }
}
