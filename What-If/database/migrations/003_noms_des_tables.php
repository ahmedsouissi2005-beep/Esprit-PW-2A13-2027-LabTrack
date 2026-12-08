<?php
/**
 * What-If/database/migrations/003_noms_des_tables.php
 * Les 4 tables du programme bien-être perdent le préfixe « coach » :
 *   etsi_coach_programme -> etsi_programme      etsi_coach_categorie -> etsi_categorie
 *   etsi_coach_suivi     -> etsi_suivi          etsi_coach_aliment   -> etsi_aliment
 * Les données restent en place (RENAME TABLE) ; les index et les clés étrangères prennent les nouveaux noms,
 * avec les mêmes colonnes et les mêmes règles (suppression en cascade, ou interdite pour une catégorie
 * qui contient des aliments). MariaDB 10.4 ne sait pas renommer un index (RENAME INDEX arrive en 10.5) :
 * le nouvel index est créé, puis l'ancien supprimé.
 * Chaque étape vérifie l'état réel de la base : la migration peut être rejouée après une interruption.
 */
return static function (PDO $db): void {
    $tables = ['etsi_coach_programme' => 'etsi_programme', 'etsi_coach_suivi' => 'etsi_suivi',
               'etsi_coach_categorie' => 'etsi_categorie', 'etsi_coach_aliment' => 'etsi_aliment'];
    foreach ($tables as $old => $new) {
        if (WhatIfSchema::tableExists($db, $old) && !WhatIfSchema::tableExists($db, $new)) {
            $db->exec("RENAME TABLE $old TO $new");   // InnoDB fait suivre les clés étrangères vers la table renommée
        }
    }

    // 1. Anciennes clés étrangères retirées, pour pouvoir remplacer les index qui les portent
    foreach (['etsi_programme' => 'fk_coach_prog_user', 'etsi_suivi' => 'fk_coach_suivi_prog', 'etsi_aliment' => 'fk_coach_aliment_cat'] as $table => $fk) {
        if (WhatIfSchema::foreignKeyExists($db, $table, $fk)) {
            $db->exec("ALTER TABLE $table DROP FOREIGN KEY $fk");
        }
    }

    // 2. Index sous leur nouveau nom (le nouveau d'abord : la colonne n'est jamais sans index)
    $indexes = [
        ['etsi_programme', 'idx_coach_prog_user', 'idx_programme_user', 'KEY idx_programme_user (user_id)'],
        ['etsi_suivi', 'uq_coach_suivi', 'uq_suivi_jour', 'UNIQUE KEY uq_suivi_jour (programme_id, date_suivi)'],
        ['etsi_categorie', 'uq_coach_categorie', 'uq_categorie_nom', 'UNIQUE KEY uq_categorie_nom (nom_fr)'],
        ['etsi_aliment', 'uq_coach_aliment', 'uq_aliment_nom', 'UNIQUE KEY uq_aliment_nom (nom_fr)'],
        ['etsi_aliment', 'idx_coach_aliment_cat', 'idx_aliment_categorie', 'KEY idx_aliment_categorie (categorie_id, actif)'],
    ];
    foreach ($indexes as [$table, $old, $new, $definition]) {
        if (!WhatIfSchema::indexExists($db, $table, $new)) {
            $db->exec("ALTER TABLE $table ADD $definition");
        }
        if (WhatIfSchema::indexExists($db, $table, $old)) {
            $db->exec("ALTER TABLE $table DROP INDEX $old");
        }
    }

    // 3. Clés étrangères sous leur nouveau nom, mêmes règles qu'avant
    $foreignKeys = [
        ['etsi_programme', 'fk_programme_user', 'FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE'],
        ['etsi_suivi', 'fk_suivi_programme', 'FOREIGN KEY (programme_id) REFERENCES etsi_programme(id) ON DELETE CASCADE'],
        ['etsi_aliment', 'fk_aliment_categorie', 'FOREIGN KEY (categorie_id) REFERENCES etsi_categorie(id) ON DELETE RESTRICT'],
    ];
    foreach ($foreignKeys as [$table, $name, $definition]) {
        if (!WhatIfSchema::foreignKeyExists($db, $table, $name)) {
            $db->exec("ALTER TABLE $table ADD CONSTRAINT $name $definition");
        }
    }
};
