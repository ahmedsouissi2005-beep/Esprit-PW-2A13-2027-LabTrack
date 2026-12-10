<?php
/**
 * config/etsi_autoload.php
 * Module 5 « Et si… » (Yassine) : chargé par index.php, par le script de migration et par les tests.
 *  - LABTRACK_PATH : racine du projet ;
 *  - chargement automatique des classes du module (contrôleurs et services dans controllers/,
 *    modèles dans models/), seulement pour une classe qui n'est pas encore chargée.
 */
if (!defined('LABTRACK_PATH')) {
    define('LABTRACK_PATH', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Z][A-Za-z0-9]*$/', $class)) {
        return;
    }
    foreach (['controllers', 'models'] as $dir) {
        $file = LABTRACK_PATH . '/' . $dir . '/' . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
