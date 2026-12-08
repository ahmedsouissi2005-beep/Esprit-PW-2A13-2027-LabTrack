<?php
/**
 * What-If/bootstrap.php
 * Point d'entrée du module 5 What-If (« Et si… »), chargé une seule fois par index.php
 * (ainsi que par les tests et par le script de migration en ligne de commande).
 *
 *  - WHATIF_PATH   : dossier du module (What-If/) ;
 *  - LABTRACK_PATH : racine du projet (fichiers communs : config/, controllers/, views/).
 *  - Chargement automatique des classes du module : une classe « Nom » est cherchée dans
 *    What-If/backend/controllers, services puis models (fichier Nom.php), et seulement là.
 *    Les classes communes du projet (Controller, AuthController, Database…) restent chargées par index.php.
 *
 * Les routes du module sont dans What-If/config/routes.php (ajoutées à config/routes.php),
 * ses textes dans What-If/config/lang/ (chargés par AuthController::translationsFor).
 * Les tables du module sont créées et mises à jour par ses migrations (What-If/database/migrations).
 */
if (!defined('WHATIF_PATH')) {
    define('WHATIF_PATH', __DIR__);
    define('LABTRACK_PATH', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $class)) {
        return;
    }
    foreach (['controllers', 'services', 'models'] as $dir) {
        $file = WHATIF_PATH . '/backend/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
