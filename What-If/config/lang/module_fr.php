<?php
/**
 * What-If/config/lang/module_fr.php - Module What-If : navigation entre l'assistant et le programme,
 * valeurs reprises du dossier médical et formulaire « Préparer mon programme », en français.
 * Chargé par What-If/config/lang/fr.php.
 */
return [
    // Navigation du module
    'etsi_tab_assistant'   => 'Assistant What-If',
    'etsi_tab_programme'   => 'Mon programme',

    // Valeurs reprises du dossier médical (lecture seule)
    'etsi_med_none'        => 'Vous n’avez pas encore de dossier médical. En le remplissant (allergies, maladies, traitements), ce formulaire sera pré-rempli pour vous.',
    'etsi_med_create'      => 'Ouvrir mon dossier médical',
    'etsi_med_caution'     => 'Votre dossier mentionne un traitement, une maladie chronique ou des symptômes récents : avant un changement important (sport intense, régime), demandez conseil à votre médecin.',
    'etsi_med_badge'       => 'Dossier',
    'etsi_med_badge_help'  => 'Valeur reprise de votre dossier médical',
    'etsi_med_prefilled'   => 'Les valeurs marquées « Dossier » viennent de votre dossier médical. Vérifiez-les et modifiez-les si besoin.',

    // Formulaire « Préparer mon programme »
    'etsi_f_title'          => 'Préparer mon programme',
    'etsi_f_intro'          => 'Répondez à ces questions : LabTrack calcule vos besoins, puis prépare un programme repas, sport et sommeil adapté, que vous suivrez jour après jour.',
    'etsi_f_new'            => 'Nouveau programme',
    'etsi_f_back'           => 'Retour à mon programme',
    'etsi_f_lists_help'     => 'Cochez ce qui vous concerne. Rien de coché : aucun.',
    'etsi_f_other'          => 'Autre (à préciser)',
    'etsi_f_duree'          => 'Durée du programme',
    'etsi_f_weeks'          => 'semaines',
    'etsi_f_duree_help'     => 'De 4 à 26 semaines : vous noterez vos progrès chaque jour pendant cette période.',
    'etsi_f_section_ai'     => 'Préparation',
    'etsi_f_ai'             => 'Préparer le programme avec Gemini (IA de Google)',
    'etsi_f_ai_help'        => 'Vos réponses à ce formulaire (jamais votre nom ni votre e-mail) sont envoyées à Google Gemini, offre gratuite : Google peut les conserver et les faire relire. Sans cette case, le programme est préparé avec les règles de LabTrack.',
    'etsi_f_ai_off'         => 'Gemini n’est pas configuré sur ce serveur : le programme sera préparé avec les règles de LabTrack.',
    'etsi_f_submit'         => 'Préparer mon programme',
    'etsi_f_loading_title'  => 'Préparation de votre programme…',
    'etsi_f_loading_text'   => 'Avec Gemini, cela peut prendre une à deux minutes. Gardez cette page ouverte.',
    'etsi_f_errors'         => 'Certains champs sont à corriger : ils sont signalés ci-dessous.',
    'etsi_f_err_required'   => 'Ce champ est obligatoire.',
    'etsi_f_err_duree'      => 'Choisissez une durée entre %d et %d semaines.',
    'etsi_f_ready_ai'       => 'Votre programme est prêt : il a été préparé avec Gemini, puis vérifié par LabTrack.',
    'etsi_f_ready_rules'    => 'Votre programme est prêt : il a été préparé avec les règles de LabTrack.',
    'etsi_f_ready_fallback' => 'Votre programme est prêt. Gemini n’a pas pu répondre (indisponible ou limite du jour atteinte) : il a été préparé avec les règles de LabTrack.',
    'etsi_f_help_genre'     => 'Sert seulement à estimer vos besoins en énergie.',
    'etsi_f_help_eau'       => '1 verre ≈ 0,25 L',
    'etsi_f_help_activite'  => 'Un peu : 1 à 2 fois par semaine · modérée : 3 à 4 fois · intense : 5 fois ou plus.',
    'etsi_f_help_assis'     => 'Travail, écrans et transports compris.',
    'etsi_f_help_tca'       => 'Anorexie, boulimie… Votre réponse reste privée.',
    'etsi_f_help_climat'    => 'Vivez-vous ou faites-vous souvent du sport dans la chaleur ?',
];
