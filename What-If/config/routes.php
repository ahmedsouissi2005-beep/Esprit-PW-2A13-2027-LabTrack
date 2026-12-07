<?php
/**
 * What-If/config/routes.php
 * Routes du module What-If (« Et si… »), ajoutées à la table commune par config/routes.php.
 * page => [Contrôleur, méthode]. Les actions POST revérifient le jeton CSRF et le propriétaire.
 */
return [
    // ----- Frontoffice : assistant What-If (Google Gemini) -----
    'etsi'     => ['AssistantController', 'page'],   // conversations (?id= : conversation ouverte au chargement)
    'etsi_api' => ['AssistantController', 'api'],    // POST JSON (X-CSRF-Token) : state, open, send, delete, consent, withdraw, transcribe (dictée)

    // ----- Frontoffice : mon programme bien-être et suivi -----
    'etsi_programme'        => ['ProgrammeController', 'page'],            // tableau de bord + suivi (?id=, ?tab=)
    'etsi_programme_form'   => ['ProgrammeController', 'form'],            // formulaire puis préparation du programme
    'etsi_programme_print'  => ['ProgrammeController', 'printProgramme'],  // programme imprimable (?id=)
    'etsi_programme_week'   => ['ProgrammeController', 'weekToggle'],      // POST : cocher / décocher une semaine
    'etsi_programme_delete' => ['ProgrammeController', 'deleteProgramme'], // POST : supprimer un programme
    'etsi_suivi_delete'     => ['ProgrammeController', 'suiviDelete'],     // POST : supprimer la journée d'aujourd'hui

    // ----- Backoffice (administrateur) -----
    'admin_etsi'                  => ['CoachAdminController', 'dashboard'],       // statistiques + catalogue d'aliments
    'admin_etsi_categorie'        => ['CoachAdminController', 'categorieForm'],   // catégorie : ajout / modification (?id=)
    'admin_etsi_categorie_delete' => ['CoachAdminController', 'categorieDelete'], // POST : supprimer (si elle est vide)
    'admin_etsi_aliment'          => ['CoachAdminController', 'alimentForm'],     // aliment : ajout / modification (?id=)
    'admin_etsi_aliment_toggle'   => ['CoachAdminController', 'alimentToggle'],   // POST : activer / désactiver
    'admin_etsi_aliment_delete'   => ['CoachAdminController', 'alimentDelete'],   // POST : supprimer
];
