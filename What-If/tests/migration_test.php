<?php
/**
 * What-If/tests/migration_test.php - migrations de la base du module (WhatIfMigrator, What-If/database/migrations).
 *
 * Chaque scénario travaille dans une base temporaire (wi_migration_test_…), créée puis supprimée par le test :
 * la base du projet n'est jamais modifiée. Seule une table « utilisateur » minimale y est créée, pour les clés
 * étrangères (même type d'identifiant que la vraie).
 *  1. découpage des fichiers SQL (chaînes, commentaires) ;
 *  2. dossier de migrations : numéros en double refusés, migration en échec jamais notée puis reprise ;
 *  3. base neuve : tables, index, clés étrangères, catalogue de départ, deuxième passage sans effet,
 *     catalogue jamais réinséré, rôle choisi par l'administrateur jamais remis, suppressions en cascade ;
 *  4. base créée par une ancienne version du module (sans le rôle des catégories, sans le type « voix »,
 *     avec des données) : données gardées, rôles retrouvés, même structure finale qu'une base neuve ;
 *  5. renommage interrompu au milieu : la migration reprend et se termine.
 *
 * Lancer : php What-If/tests/migration_test.php   (MySQL démarré)
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$db = testDb(false);   // la base du projet n'est pas migrée ici : chaque scénario a sa base temporaire
$home = (string) $db->query('SELECT DATABASE()')->fetchColumn();
$temps = [];

/** Base temporaire vide (avec une table utilisateur minimale), sélectionnée sur la connexion du test */
function useTempDb(PDO $db, array &$temps): string
{
    $name = 'wi_migration_test_' . bin2hex(random_bytes(4));
    $db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $temps[] = $name;
    $db->exec("USE `$name`");
    $db->exec('CREATE TABLE utilisateur (id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    return $name;
}

/** Revient à la base du projet et supprime les bases temporaires créées par ce test (et seulement elles) */
function dropTempDbs(PDO $db, string $home, array &$temps): void
{
    $db->exec("USE `$home`");
    foreach ($temps as $name) {
        if (preg_match('/^wi_migration_test_[0-9a-f]{8}$/', $name)) {
            $db->exec("DROP DATABASE IF EXISTS `$name`");
        }
    }
    $temps = [];
}

register_shutdown_function(function () use ($db, $home, &$temps): void {
    if ($temps !== []) {
        dropTempDbs($db, $home, $temps);
    }
});

/** Structure des tables (SHOW CREATE TABLE sans le compteur AUTO_INCREMENT), pour comparer deux bases */
function schemaOf(PDO $db, array $tables): array
{
    $schema = [];
    foreach ($tables as $table) {
        $create = (string) $db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        $schema[$table] = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
    }
    return $schema;
}

function count1(PDO $db, string $sql, array $params = []): int
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** Vrai si la requête est refusée par MariaDB avec ce code SQLSTATE */
function refused(PDO $db, string $sql, string $state = '23000'): bool
{
    try {
        $db->exec($sql);
        return false;
    } catch (PDOException $e) {
        return $e->getCode() === $state;
    }
}

$versions = ['001_tables_initiales', '002_mise_a_niveau', '003_noms_des_tables', '004_catalogue_depart'];
$tables = ['etsi_ia_conversation', 'etsi_ia_message', 'etsi_ia_appel', 'etsi_ia_accord', 'etsi_programme', 'etsi_suivi', 'etsi_categorie', 'etsi_aliment'];
$oldTables = ['etsi_coach_programme', 'etsi_coach_suivi', 'etsi_coach_categorie', 'etsi_coach_aliment'];
$seed = require WI_TESTS_MODULE . '/database/seeds/catalogue_depart.php';

try {
    // ==========================================================
    echo "--- 1. Découpage des fichiers SQL\n";
    // ==========================================================
    $sql = "-- commentaire ; avec point-virgule\nCREATE TABLE a (x VARCHAR(5) DEFAULT ';');\n"
         . "INSERT INTO a VALUES ('l''eau ; ok'), ('c\\'est ; ok'); # fin de ligne ;\n"
         . "/* bloc ;\n sur deux lignes */ UPDATE `b;c` SET x = \"d;e\";\n"
         . "SELECT 1--2\n;\nSELECT 3";
    $parts = WhatIfMigrator::splitSql($sql);
    check('5 instructions trouvées', count($parts) === 5, json_encode($parts, JSON_UNESCAPED_UNICODE));
    check('« ; » dans une valeur par défaut gardé', ($parts[0] ?? '') === "CREATE TABLE a (x VARCHAR(5) DEFAULT ';')", (string) ($parts[0] ?? ''));
    check("guillemets doublés et échappés gardés", ($parts[1] ?? '') === "INSERT INTO a VALUES ('l''eau ; ok'), ('c\\'est ; ok')", (string) ($parts[1] ?? ''));
    check('commentaire en bloc retiré, nom entre accents graves gardé', trim((string) ($parts[2] ?? '')) === 'UPDATE `b;c` SET x = "d;e"', (string) ($parts[2] ?? ''));
    check('« -- » sans espace : pas un commentaire', ($parts[3] ?? '') === 'SELECT 1--2', (string) ($parts[3] ?? ''));
    check('dernière instruction sans « ; » gardée', ($parts[4] ?? '') === 'SELECT 3');
    $unclosed = false;
    try {
        WhatIfMigrator::splitSql("INSERT INTO a VALUES ('pas fermée);");
    } catch (RuntimeException) {
        $unclosed = true;
    }
    check('chaîne non fermée : erreur', $unclosed);
    check('fichier 001 : 8 tables', count(WhatIfMigrator::splitSql((string) file_get_contents(WI_TESTS_MODULE . '/database/migrations/001_tables_initiales.sql'))) === 8);

    // ==========================================================
    echo "\n--- 2. Dossier de migrations\n";
    // ==========================================================
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wi_migrations_' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("$dir/001_premiere.sql", 'CREATE TABLE t1 (id INT PRIMARY KEY) ENGINE=InnoDB;');
    file_put_contents("$dir/002_echec.sql", 'CREATE TABLE t2 (id INT PRIMARY KEY) ENGINE=InnoDB; INSERT INTO table_inconnue VALUES (1);');
    file_put_contents("$dir/notes.md", 'ignoré');
    file_put_contents("$dir/3_mauvais_nom.sql", 'ignoré');
    useTempDb($db, $temps);
    $m = new WhatIfMigrator($db, $dir);
    check('fichiers mal nommés ignorés', array_keys($m->available()) === ['001_premiere', '002_echec'], implode(',', array_keys($m->available())));
    check('base jamais migrée : rien d’appliqué, sans erreur', $m->applied() === []);
    $error = '';
    try {
        $m->migrate();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
    check('migration en échec : erreur qui la nomme', str_starts_with($error, 'Migration 002_echec : '), $error);
    check('migration en échec jamais notée, la précédente l’est', $m->applied() === ['001_premiere'], implode(',', $m->applied()));
    file_put_contents("$dir/002_echec.sql", 'CREATE TABLE IF NOT EXISTS t2 (id INT PRIMARY KEY) ENGINE=InnoDB; INSERT INTO t2 VALUES (1);');
    check('migration corrigée : reprise au passage suivant', $m->migrate() === ['002_echec'] && $m->pending() === []);
    check('verrou rendu après la migration', count1($db, "SELECT IS_FREE_LOCK('labtrack_etsi_migration')") === 1);
    file_put_contents("$dir/002_doublon.php", '<?php return static function (PDO $db): void {};');
    $duplicate = false;
    try {
        $m->available();
    } catch (RuntimeException $e) {
        $duplicate = str_contains($e->getMessage(), '002');
    }
    check('deux migrations avec le même numéro : refusé', $duplicate);
    unlink("$dir/002_doublon.php");
    file_put_contents("$dir/003_pas_une_fonction.php", '<?php return 42;');
    $error = '';
    try {
        $m->migrate();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
    check('migration PHP qui ne renvoie pas de fonction : refusée', str_contains($error, '003_pas_une_fonction'), $error);
    array_map('unlink', glob("$dir/*") ?: []);
    rmdir($dir);
    dropTempDbs($db, $home, $temps);

    // ==========================================================
    echo "\n--- 3. Base neuve\n";
    // ==========================================================
    useTempDb($db, $temps);
    $m = new WhatIfMigrator($db);
    check('4 migrations appliquées, dans l’ordre', $m->migrate() === $versions);
    check('les 8 tables du module existent', array_filter($tables, fn($t) => !WhatIfSchema::tableExists($db, $t)) === []);
    check('plus aucune table etsi_coach_*', array_filter($oldTables, fn($t) => WhatIfSchema::tableExists($db, $t)) === []);
    check('registre des migrations rempli', $m->applied() === $versions && $m->pending() === []);
    $newIndexes = [['etsi_programme', 'idx_programme_user'], ['etsi_suivi', 'uq_suivi_jour'], ['etsi_categorie', 'uq_categorie_nom'],
                   ['etsi_aliment', 'uq_aliment_nom'], ['etsi_aliment', 'idx_aliment_categorie']];
    check('index sous leur nouveau nom', array_filter($newIndexes, fn($i) => !WhatIfSchema::indexExists($db, $i[0], $i[1])) === []);
    check('anciens index retirés', !WhatIfSchema::indexExists($db, 'etsi_suivi', 'uq_coach_suivi') && !WhatIfSchema::indexExists($db, 'etsi_aliment', 'idx_coach_aliment_cat'));
    check('clés étrangères sous leur nouveau nom', WhatIfSchema::foreignKeyExists($db, 'etsi_programme', 'fk_programme_user')
        && WhatIfSchema::foreignKeyExists($db, 'etsi_suivi', 'fk_suivi_programme') && WhatIfSchema::foreignKeyExists($db, 'etsi_aliment', 'fk_aliment_categorie'));
    check('catalogue de départ : 8 catégories, 39 aliments', count1($db, 'SELECT COUNT(*) FROM etsi_categorie') === count($seed['categories'])
        && count1($db, 'SELECT COUNT(*) FROM etsi_aliment') === count($seed['aliments']) && count($seed['aliments']) === 39);
    $roles = $db->query('SELECT role FROM etsi_categorie ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    check('chaque catégorie de départ a son rôle', $roles === array_keys($seed['categories']), implode(',', $roles));
    check('allergène vide enregistré comme NULL', count1($db, "SELECT COUNT(*) FROM etsi_aliment WHERE allergenes = ''") === 0
        && count1($db, "SELECT COUNT(*) FROM etsi_aliment WHERE nom_fr = 'Tomate' AND allergenes IS NULL") === 1);
    check('aliment non local enregistré comme tel', count1($db, "SELECT est_local FROM etsi_aliment WHERE nom_fr = 'Banane'") === 0);
    $fresh = schemaOf($db, $tables);

    check('deuxième passage : rien à faire', $m->migrate() === [] && count1($db, 'SELECT COUNT(*) FROM etsi_migration') === 4);
    $db->exec("UPDATE etsi_categorie SET role = 'autre' WHERE nom_fr = 'Légumes'");
    (new WhatIfMigrator($db))->migrate();
    check('rôle choisi par l’administrateur jamais remis', (string) $db->query("SELECT role FROM etsi_categorie WHERE nom_fr = 'Légumes'")->fetchColumn() === 'autre');
    $db->exec('DELETE FROM etsi_aliment');
    $db->exec('DELETE FROM etsi_categorie');
    (new WhatIfMigrator($db))->migrate();
    check('catalogue vidé par l’administrateur : jamais réinséré', count1($db, 'SELECT COUNT(*) FROM etsi_categorie') === 0);

    // Règles des clés étrangères
    $db->exec("INSERT INTO utilisateur (email) VALUES ('a@example.test')");
    $uid = (int) $db->lastInsertId();
    $db->exec("INSERT INTO etsi_programme (user_id, objectif, duree_semaines, profil, estimations, contenu) VALUES ($uid, 'forme', 4, '{}', '{}', '{}')");
    $pid = (int) $db->lastInsertId();
    $db->exec("INSERT INTO etsi_suivi (programme_id, date_suivi, poids) VALUES ($pid, '2026-12-01', 70.5)");
    check('une seule journée de suivi par jour', refused($db, "INSERT INTO etsi_suivi (programme_id, date_suivi) VALUES ($pid, '2026-12-01')"));
    check('suivi d’un programme inconnu : refusé', refused($db, "INSERT INTO etsi_suivi (programme_id, date_suivi) VALUES (999999, '2026-12-02')"));
    $db->exec("INSERT INTO etsi_ia_conversation (user_id, titre) VALUES ($uid, 'test')");
    $cid = (int) $db->lastInsertId();
    $db->exec("INSERT INTO etsi_ia_message (conversation_id, role, contenu) VALUES ($cid, 'user', 'bonjour')");
    $db->exec("INSERT INTO etsi_ia_appel (user_id, type, statut) VALUES ($uid, 'voix', 'ok')");
    $db->exec("INSERT INTO etsi_ia_accord (user_id, version) VALUES ($uid, 2)");
    $db->exec("INSERT INTO etsi_categorie (nom_fr, role) VALUES ('Épices', 'autre')");
    $cat = (int) $db->lastInsertId();
    $db->exec("INSERT INTO etsi_aliment (categorie_id, nom_fr, kcal, proteines, glucides, lipides) VALUES ($cat, 'Cumin', 375, 17.8, 44.2, 22.3)");
    check('catégorie qui contient des aliments : suppression refusée', refused($db, "DELETE FROM etsi_categorie WHERE id = $cat"));
    $db->exec("DELETE FROM utilisateur WHERE id = $uid");
    $left = count1($db, 'SELECT (SELECT COUNT(*) FROM etsi_programme) + (SELECT COUNT(*) FROM etsi_suivi) + (SELECT COUNT(*) FROM etsi_ia_conversation)
                         + (SELECT COUNT(*) FROM etsi_ia_message) + (SELECT COUNT(*) FROM etsi_ia_appel) + (SELECT COUNT(*) FROM etsi_ia_accord)');
    check('compte supprimé : programmes, suivi, conversations, appels et accord supprimés avec lui', $left === 0, "$left ligne(s) restante(s)");
    dropTempDbs($db, $home, $temps);

    // ==========================================================
    echo "\n--- 4. Base créée par une ancienne version du module\n";
    // ==========================================================
    useTempDb($db, $temps);
    // Tables telles que les premières versions les créaient : catégories sans rôle, journal sans le type « voix »
    $legacy = (string) file_get_contents(WI_TESTS_MODULE . '/database/migrations/001_tables_initiales.sql');
    $legacy = str_replace("    role ENUM('legumes','fruits','cereales','legumineuses','proteines','laitiers','graisses','boissons','autre') NOT NULL DEFAULT 'autre',\n", '', $legacy);
    $legacy = str_replace("type ENUM('assistant','programme','voix') NOT NULL", "type ENUM('assistant','programme') NOT NULL", $legacy);
    check('base ancienne préparée sans rôle ni « voix »', !str_contains($legacy, "'voix'") && !str_contains($legacy, 'role ENUM(\'legumes\''));
    foreach (WhatIfMigrator::splitSql($legacy) as $statement) {
        $db->exec($statement);
    }
    $db->exec("INSERT INTO utilisateur (email) VALUES ('ancien@example.test')");
    $uid = (int) $db->lastInsertId();
    $db->exec("INSERT INTO etsi_coach_programme (id, user_id, objectif, duree_semaines, profil, estimations, contenu, semaines_faites, modele, created_at)
               VALUES (41, $uid, 'poids', 8, '{\"age\":40}', '{\"kcal\":1900}', '{\"semaines\":[]}', '1,3', 'gemini-2.5-flash', '2026-11-02 09:15:00')");
    $db->exec("INSERT INTO etsi_coach_suivi (programme_id, date_suivi, poids, eau_l, humeur, note) VALUES (41, '2026-11-03', 82.4, 1.5, 4, 'bien')");
    $db->exec("INSERT INTO etsi_coach_categorie (id, nom_fr, nom_ar, nom_en) VALUES (1, 'Légumes', 'خضروات', 'Vegetables'), (2, 'Fruits', 'فواكه', 'Fruit'), (3, 'Épices', '', '')");
    $db->exec("INSERT INTO etsi_coach_aliment (categorie_id, nom_fr, kcal, proteines, glucides, lipides, allergenes) VALUES (1, 'Tomate', 18, 0.9, 3.9, 0.2, NULL), (2, 'Orange', 47, 0.9, 12.0, 0.1, NULL)");
    $db->exec("INSERT INTO etsi_ia_conversation (id, user_id, titre, memoire) VALUES (7, $uid, 'Et si je dormais plus ?', '[\"sommeil\"]')");
    $db->exec("INSERT INTO etsi_ia_message (conversation_id, role, contenu) VALUES (7, 'user', 'Et si je dormais 8 h ?'), (7, 'assistant', 'Réponse')");
    $db->exec("INSERT INTO etsi_ia_appel (user_id, type, statut, modele, duree_ms) VALUES ($uid, 'programme', 'ok', 'gemini-2.5-flash', 5200)");

    $m = new WhatIfMigrator($db);
    check('4 migrations appliquées à la base ancienne', $m->migrate() === $versions);
    $p = $db->query('SELECT * FROM etsi_programme WHERE id = 41')->fetch();
    check('programme gardé (même identifiant, mêmes données)', is_array($p) && (int) $p['user_id'] === $uid && $p['semaines_faites'] === '1,3'
        && $p['contenu'] === '{"semaines":[]}' && $p['created_at'] === '2026-11-02 09:15:00', json_encode($p));
    check('journée de suivi gardée', count1($db, "SELECT COUNT(*) FROM etsi_suivi WHERE programme_id = 41 AND date_suivi = '2026-11-03' AND poids = 82.4 AND note = 'bien'") === 1);
    check('conversation et messages gardés', count1($db, 'SELECT COUNT(*) FROM etsi_ia_message WHERE conversation_id = 7') === 2
        && (string) $db->query('SELECT titre FROM etsi_ia_conversation WHERE id = 7')->fetchColumn() === 'Et si je dormais plus ?');
    check('journal des appels gardé, type « voix » ajouté', count1($db, "SELECT COUNT(*) FROM etsi_ia_appel WHERE type = 'programme'") === 1
        && str_contains((string) WhatIfSchema::columnType($db, 'etsi_ia_appel', 'type'), "'voix'"));
    $roles = $db->query('SELECT nom_fr, role FROM etsi_categorie ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    check('catégories de départ : rôle retrouvé ; catégorie ajoutée : « autre »', $roles === ['Légumes' => 'legumes', 'Fruits' => 'fruits', 'Épices' => 'autre'], json_encode($roles, JSON_UNESCAPED_UNICODE));
    check('catalogue existant : rien d’inséré', count1($db, 'SELECT COUNT(*) FROM etsi_aliment') === 2 && count1($db, 'SELECT COUNT(*) FROM etsi_categorie') === 3);
    check('plus aucune table etsi_coach_*', array_filter($oldTables, fn($t) => WhatIfSchema::tableExists($db, $t)) === []);
    $legacySchema = schemaOf($db, $tables);
    $different = array_keys(array_filter($tables, fn($t) => $legacySchema[$t] !== $fresh[$t]));
    check('même structure finale qu’une base neuve (8 tables)', $different === [], 'différences : ' . implode(', ', $different)
        . ($different !== [] ? "\n" . $legacySchema[$different[0]] . "\n---\n" . $fresh[$different[0]] : ''));
    $db->exec("DELETE FROM utilisateur WHERE id = $uid");
    check('compte supprimé : son programme et son suivi suivent (clés renommées)', count1($db, 'SELECT COUNT(*) FROM etsi_programme') === 0
        && count1($db, 'SELECT COUNT(*) FROM etsi_suivi') === 0 && count1($db, 'SELECT COUNT(*) FROM etsi_ia_conversation') === 0);
    dropTempDbs($db, $home, $temps);

    // ==========================================================
    echo "\n--- 5. Renommage interrompu\n";
    // ==========================================================
    useTempDb($db, $temps);
    // Migrations 001 et 002 appliquées et notées, puis 003 interrompue : deux tables déjà renommées,
    // une ancienne clé étrangère déjà retirée
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wi_migrations_' . bin2hex(random_bytes(4));
    mkdir($dir);
    foreach (['001_tables_initiales.sql', '002_mise_a_niveau.php'] as $file) {
        copy(WI_TESTS_MODULE . '/database/migrations/' . $file, "$dir/$file");
    }
    $first = (new WhatIfMigrator($db, $dir))->migrate();
    array_map('unlink', glob("$dir/*") ?: []);
    rmdir($dir);
    check('001 et 002 appliquées d’abord', $first === ['001_tables_initiales', '002_mise_a_niveau']);
    $db->exec('RENAME TABLE etsi_coach_programme TO etsi_programme, etsi_coach_suivi TO etsi_suivi');
    $db->exec('ALTER TABLE etsi_suivi DROP FOREIGN KEY fk_coach_suivi_prog');
    $m = new WhatIfMigrator($db);
    check('migrations terminées malgré l’état intermédiaire', $m->migrate() === ['003_noms_des_tables', '004_catalogue_depart'] && $m->pending() === []);
    $resumed = schemaOf($db, $tables);
    $different = array_keys(array_filter($tables, fn($t) => $resumed[$t] !== $fresh[$t]));
    check('même structure finale qu’une base neuve', $different === [], 'différences : ' . implode(', ', $different));
    dropTempDbs($db, $home, $temps);
} finally {
    dropTempDbs($db, $home, $temps);
}

check('connexion revenue sur la base du projet', (string) $db->query('SELECT DATABASE()')->fetchColumn() === $home);
check('aucune base temporaire restante', count1($db, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'wi\\_migration\\_test\\_%'") === 0);
finish();
