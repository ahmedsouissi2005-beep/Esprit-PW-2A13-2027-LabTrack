<?php
/**
 * config/database.php
 * Connexion PDO sécurisée - patron de conception Singleton
 * (une seule connexion partagée par toute l'application)
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function getConnexion(): PDO
    {
        if (!isset(self::$pdo)) {
            // Réglages propres à chaque ordinateur (config/database.local.php, jamais publié dans Git)
            $local = is_file(__DIR__ . '/database.local.php') ? require __DIR__ . '/database.local.php' : [];
            try {
                self::$pdo = new PDO(
                    // --- À adapter à votre configuration MySQL / phpMyAdmin ---
                    'mysql:host=' . ($local['host'] ?? 'localhost') . ';dbname=' . ($local['dbname'] ?? 'labtrack') . ';charset=utf8mb4',
                    $local['user'] ?? 'root',
                    $local['password'] ?? '', // mot de passe MySQL si nécessaire
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false, // vraies requêtes préparées (anti injection SQL)
                    ]
                );
            } catch (Exception $e) {
                die('Erreur: ' . $e->getMessage());
            }
        }
        return self::$pdo;
    }
}
