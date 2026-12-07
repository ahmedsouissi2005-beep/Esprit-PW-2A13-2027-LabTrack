<?php
/**
 * What-If/config/coach_questions.php
 * Questions du formulaire « Préparer mon programme » (module What-If), dans l'ordre du formulaire.
 * Libellés traduits dans What-If/config/lang/ : etsi_ql_<clé> (libellé), etsi_qu_<clé> (unité),
 * etsi_o_<clé>_<option> (options), etsi_c_g_<groupe> (rubriques).
 * Affichage : What-If/pages/front/etsi_programme_form.php ; vérification : ProgrammeController::readForm et parse.
 *
 * Types :
 *  - number : nombre entre min et max (decimal = une décimale autorisée), unité affichée
 *  - choice : une option de la liste
 *  - time   : heure HH:MM
 *  - text   : liste de cases à cocher, plus un champ « autre » (200 caractères) ; « none » = aucun
 * when : la question ne s'applique que si toutes ces conditions sont vraies pour les réponses précédentes
 *        (champ => ['in' => [options]] ou ['min' => n, 'max' => n]). La même règle est lue par
 *        ProgrammeController::applies (PHP) et par What-If/assets/js/etsi-programme-form.js (affichage).
 * group : rubrique du formulaire.
 *
 * answers (listes) : option => mots enregistrés. Les mots sont en français, quelle que soit la langue
 * de l'interface, car ce sont eux que lisent les règles (allergènes du catalogue, zones à ménager,
 * maladies du rein ou du cœur…) ; le programme affiche le libellé traduit (etsi_o_<clé>_<option>).
 * multi : plusieurs éléments possibles dans la même réponse.
 */
return [
    'age'          => ['type' => 'number', 'min' => 13, 'max' => 100, 'decimal' => false, 'group' => 'profil'],
    'genre'        => ['type' => 'choice', 'options' => ['femme', 'homme', 'autre'], 'group' => 'profil'],
    'grossesse'    => ['type' => 'choice', 'options' => ['non', 'enceinte', 'allaitement'], 'group' => 'profil',
                       'when' => ['genre' => ['in' => ['femme']], 'age' => ['min' => 15, 'max' => 50]]],
    'poids'        => ['type' => 'number', 'min' => 30, 'max' => 250, 'decimal' => true, 'group' => 'profil'],
    'taille'       => ['type' => 'number', 'min' => 120, 'max' => 220, 'decimal' => false, 'group' => 'profil'],
    'objectif'     => ['type' => 'choice', 'options' => ['perte', 'muscle', 'maintien', 'forme'], 'group' => 'objectif'],
    'coucher'      => ['type' => 'time', 'group' => 'sommeil'],
    'lever'        => ['type' => 'time', 'group' => 'sommeil'],
    'eau'          => ['type' => 'number', 'min' => 0, 'max' => 8, 'decimal' => true, 'group' => 'habitudes'],
    'activite'     => ['type' => 'choice', 'options' => ['sedentaire', 'legere', 'moderee', 'intense'], 'group' => 'sport'],
    'niveau'       => ['type' => 'choice', 'options' => ['debutant', 'intermediaire', 'avance'], 'group' => 'sport'],
    'jours_sport'  => ['type' => 'number', 'min' => 0, 'max' => 7, 'decimal' => false, 'group' => 'sport'],
    'duree_seance' => ['type' => 'choice', 'options' => ['15', '20', '30', '45', '60', '90'], 'group' => 'sport',
                       'when' => ['jours_sport' => ['min' => 1]]],
    'salle'        => ['type' => 'choice', 'options' => ['oui', 'non'], 'group' => 'sport'],
    'equipement'   => ['type' => 'text', 'group' => 'sport', 'multi' => true,
                       'answers' => ['none' => [], 'halteres' => ['haltères'], 'elastiques' => ['élastiques'], 'tapis' => ['tapis de sol'],
                                     'corde' => ['corde à sauter'], 'velo' => ['vélo d’appartement']]],
    'assis'        => ['type' => 'number', 'min' => 0, 'max' => 18, 'decimal' => false, 'group' => 'habitudes'],
    'tabac'        => ['type' => 'choice', 'options' => ['non', 'ancien', 'occasionnel', 'quotidien', 'chicha'], 'group' => 'habitudes'],
    'cigarettes'   => ['type' => 'number', 'min' => 1, 'max' => 60, 'decimal' => false, 'group' => 'habitudes',
                       'when' => ['tabac' => ['in' => ['occasionnel', 'quotidien']]]],
    'regime'       => ['type' => 'choice', 'options' => ['omnivore', 'halal', 'pescetarien', 'vegetarien', 'vegetalien'], 'group' => 'alimentation'],
    'repas'        => ['type' => 'number', 'min' => 2, 'max' => 6, 'decimal' => false, 'group' => 'alimentation'],
    'allergies'    => ['type' => 'text', 'group' => 'alimentation', 'multi' => true,
                       'answers' => ['none' => [], 'arachides' => ['arachides'], 'fruits_coque' => ['fruits à coque'], 'lait' => ['lactose'],
                                     'oeufs' => ['œuf'], 'poisson' => ['poisson'], 'fruits_mer' => ['fruits de mer'], 'gluten' => ['gluten'],
                                     'soja' => ['soja'], 'sesame' => ['sésame']]],
    'intolerances' => ['type' => 'text', 'group' => 'alimentation', 'multi' => true,
                       'answers' => ['none' => [], 'lactose' => ['lactose'], 'gluten' => ['gluten'], 'fructose' => ['fructose']]],
    'detestes'     => ['type' => 'text', 'group' => 'alimentation', 'multi' => true,
                       'answers' => ['none' => [], 'poisson' => ['poisson'], 'viande_rouge' => ['agneau', 'bœuf'], 'poulet' => ['poulet'],
                                     'oeufs' => ['œuf'], 'legumineuses' => ['légumineuses'], 'laitages' => ['lactose'],
                                     'epinards' => ['épinards'], 'courgette' => ['courgette'], 'poivron' => ['poivron']]],
    'blessures'    => ['type' => 'text', 'group' => 'sante', 'multi' => true,
                       'answers' => ['none' => [], 'genou' => ['genou'], 'dos' => ['dos'], 'epaule' => ['épaule'], 'poignet' => ['poignet'],
                                     'cheville' => ['cheville'], 'hanche' => ['hanche']]],
    'maladies'     => ['type' => 'text', 'group' => 'sante', 'multi' => true,
                       'answers' => ['none' => [], 'diabete' => ['diabète'], 'hypertension' => ['hypertension'], 'coeur' => ['maladie cardiaque'],
                                     'reins' => ['maladie des reins'], 'asthme' => ['asthme'], 'thyroide' => ['thyroïde'], 'cholesterol' => ['cholestérol']]],
    'medicaments'  => ['type' => 'text', 'group' => 'sante', 'multi' => true,
                       'answers' => ['none' => [], 'tension' => ['traitement de la tension'], 'diabete' => ['traitement du diabète'],
                                     'thyroide' => ['traitement de la thyroïde'], 'anticoagulant' => ['anticoagulant'],
                                     'antidepresseur' => ['antidépresseur'], 'autre' => ['autre traitement']]],
    'tca'          => ['type' => 'choice', 'options' => ['non', 'oui', 'sans_reponse'], 'group' => 'sante'],
    'climat'       => ['type' => 'choice', 'options' => ['tempere', 'chaud'], 'group' => 'habitudes'],
];
