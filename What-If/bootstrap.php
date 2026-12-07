<?php
/**
 * What-If/bootstrap.php
 * Point d'entrée du module 5 What-If (« Et si… »), chargé une seule fois par index.php.
 *
 *  - WHATIF_PATH   : dossier du module (What-If/) ;
 *  - LABTRACK_PATH : racine du projet (fichiers communs : config/, controllers/, views/).
 *
 * Les routes du module sont dans What-If/config/routes.php (ajoutées à config/routes.php),
 * ses textes dans What-If/config/lang/ (chargés par AuthController::translationsFor).
 * Doit être chargé après controllers/Controller.php (les contrôleurs du module en héritent).
 */
if (!defined('WHATIF_PATH')) {
    define('WHATIF_PATH', __DIR__);
    define('LABTRACK_PATH', dirname(__DIR__));
}

require_once WHATIF_PATH . '/backend/controllers/WhatIfController.php';
require_once WHATIF_PATH . '/backend/controllers/AssistantController.php';
require_once WHATIF_PATH . '/backend/controllers/ProgrammeController.php';
require_once WHATIF_PATH . '/backend/controllers/CoachAdminController.php';
