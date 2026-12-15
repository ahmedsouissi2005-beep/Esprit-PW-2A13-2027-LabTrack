<?php
/**
 * tests/etsi/programme_http_test.php - pages « Mon programme » et backoffice du module, par HTTP à travers Apache.
 *
 * Toujours : accès refusé sans connexion, formulaire incomplet (erreurs par champ, rien d'enregistré), formulaire
 * valide (programme des règles, réponses lues comme prévu), programme affiché et imprimable, étapes cochées, suivi du
 * jour (valeurs vérifiées), jeton CSRF obligatoire, programme d'un autre compte inaccessible, suppression,
 * backoffice réservé à l'administrateur (tableau de bord, formulaires du catalogue, recherche).
 * Avec le serveur Gemini simulé, si config/etsi.env n'existe pas (un fichier .env temporaire le désigne, supprimé à la
 * fin) : programme préparé par Gemini puis vérifié, et repli sur les règles quand Gemini ne répond pas.
 * Comptes de test (…@example.test) créés puis supprimés ; journaux d'Apache et de PHP relus à la fin.
 *
 * Lancer : php tests/etsi/programme_http_test.php http://localhost/<dossier du projet>/index.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$base = localUrl($argv[1] ?? null);
requireServer($base);
$db = testDb();
$logs = logSizes();
$fr = (require WI_TESTS_ROOT . '/config/lang/fr.php') + (require WI_TESTS_ROOT . '/config/lang/etsi/fr.php');
$envFile = WI_TESTS_ROOT . '/config/etsi.env';
$envCreated = false;
$jars = [];
$jar = function () use (&$jars): string {
    return $jars[] = (string) tempnam(sys_get_temp_dir(), 'wi');
};
$noPhpError = fn(string $html): bool => !preg_match('/(Warning|Fatal error|Notice|Deprecated|Uncaught)\b/', $html);
$flash = fn(string $html, string $key): bool => str_contains($html, htmlspecialchars($fr[$key], ENT_QUOTES, 'UTF-8'));
$value = function (string $sql, array $params) use ($db) {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
};
/** Jeton CSRF de la session, lu sur une page du site */
$token = fn(string $jar, string $page = 'etsi_programme_form'): string => csrfFrom(httpRequest($jar, "$base?page=$page")[1]);
/** Identifiant du programme dans la redirection qui suit le formulaire */
$createdId = fn(string $headers): int => preg_match('/^Location: index\.php\?page=etsi_programme&id=(\d+)\s*$/mi', $headers, $m) ? (int) $m[1] : 0;

// Formulaire tel que le navigateur l'envoie, et réponses attendues après lecture par ProgrammeController::readForm
$post = ['age' => '29', 'genre' => 'femme', 'grossesse' => 'non', 'poids' => '68,5', 'taille' => '1m66', 'objectif' => 'forme',
    'coucher' => '23h30', 'lever' => '7:00', 'eau' => '1.2', 'activite' => 'legere', 'niveau' => 'debutant', 'jours_sport' => '3',
    'duree_seance' => '30', 'salle' => 'non', 'equipement' => ['tapis'], 'equipement_autre' => '', 'assis' => '8', 'tabac' => 'non',
    'cigarettes' => '10', 'regime' => 'halal', 'repas' => '3', 'allergies' => ['arachides'], 'allergies_autre' => '',
    'intolerances' => ['none'], 'intolerances_autre' => '', 'detestes' => ['none'], 'detestes_autre' => 'aubergine',
    'blessures' => ['genou'], 'blessures_autre' => '', 'maladies' => ['none'], 'maladies_autre' => '', 'medicaments' => ['none'],
    'medicaments_autre' => '', 'tca' => 'non', 'climat' => 'chaud', 'duree' => '6'];
$parsed = ['age' => '29', 'genre' => 'femme', 'grossesse' => 'non', 'poids' => '68.5', 'taille' => '166', 'objectif' => 'forme',
    'coucher' => '23:30', 'lever' => '07:00', 'eau' => '1.2', 'activite' => 'legere', 'niveau' => 'debutant', 'jours_sport' => '3',
    'duree_seance' => '30', 'salle' => 'non', 'equipement' => 'tapis de sol', 'assis' => '8', 'tabac' => 'non', 'regime' => 'halal',
    'repas' => '3', 'allergies' => 'arachides', 'intolerances' => '', 'detestes' => '', 'blessures' => 'genou', 'maladies' => '',
    'medicaments' => '', 'tca' => 'non', 'climat' => 'chaud', 'duree' => '6'];

$a = createTestUser($db);
$b = createTestUser($db);
$admin = createTestUser($db, 'admin');
$programmeId = 0;
try {
    // ================= Sans connexion =================
    echo "--- Sans connexion ---\n";
    $anon = $jar();
    foreach (['etsi_programme', 'etsi_programme_form', 'etsi_programme_print&id=1', 'admin_etsi'] as $page) {
        [$c, , $h] = httpRequest($anon, "$base?page=$page");
        check("$page : redirection vers la connexion", $c === 302 && (bool) preg_match('/^Location: index\.php\?page=login\s*$/mi', $h), "code $c");
    }

    // ================= Pages du compte A =================
    echo "\n--- Pages du programme (compte connecté) ---\n";
    $jarA = $jar();
    check('connexion du compte de test A', httpLogin($jarA, $base, $a['email'], $a['password']) === 302);
    foreach (['etsi_programme' => 'lt-part-empty', 'etsi_programme_form' => 'data-pf '] as $page => $marker) {
        [$c, $body] = httpRequest($jarA, "$base?page=$page");
        check("$page : affichée sans erreur PHP", $c === 200 && str_contains($body, $marker) && $noPhpError($body), "code $c");
    }

    // ================= Formulaire =================
    echo "\n--- Formulaire « Mon programme » ---\n";
    $bad = ['csrf_token' => $token($jarA), 'age' => '7', 'tabac' => 'quotidien', 'duree' => '40'] + $post;
    unset($bad['objectif'], $bad['cigarettes']);
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme_form", $bad);
    check('formulaire incomplet : page réaffichée avec les erreurs', $c === 200 && str_contains($body, 'alert-danger'), "code $c");
    check('erreurs signalées sur l\'âge, l\'objectif, les cigarettes (fumeuse quotidienne) et la durée',
        str_contains($body, 'name="age" class="form-control is-invalid"') && str_contains($body, 'is-invalid" data-pf-field="objectif"')
        && str_contains($body, 'name="cigarettes" class="form-control is-invalid"') && str_contains($body, 'name="duree" class="form-control is-invalid"'));
    [$c] = httpRequest($jarA, "$base?page=etsi_programme_form", ['csrf_token' => 'jeton-faux'] + $post);
    check('jeton CSRF faux : rien d\'enregistré', $c === 200 && (int) $value('SELECT COUNT(*) FROM etsi_programme WHERE user_id = :u', ['u' => $a['id']]) === 0);

    [$c, , $h] = httpRequest($jarA, "$base?page=etsi_programme_form", ['csrf_token' => $token($jarA)] + $post);
    $programmeId = $createdId($h);
    check('formulaire valide : programme créé, redirection vers sa page', $c === 302 && $programmeId > 0, "code $c");
    $row = $db->query('SELECT modele, profil, duree_semaines FROM etsi_programme WHERE id = ' . $programmeId)->fetch() ?: [];
    check('programme préparé avec les règles de LabTrack (Gemini non demandé)', ($row['modele'] ?? '') === 'regles' && (int) $row['duree_semaines'] === 6);
    $profile = json_decode((string) ($row['profil'] ?? ''), true) ?: [];
    check('réponses lues comme prévu (1m66, 68,5, 23h30, cases cochées, « aucun », question conditionnelle)', $profile == $parsed && !isset($profile['cigarettes']),
        json_encode(array_diff_assoc($profile, $parsed) + array_diff_assoc($parsed, $profile), JSON_UNESCAPED_UNICODE));
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId");
    check('programme affiché avec le message « règles de LabTrack »', $c === 200 && str_contains($body, 'lt-prog-hero') && str_contains($body, 'id="partie-suivi"')
        && $flash($body, 'etsi_f_ready_rules') && $noPhpError($body), "code $c");
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme_print&id=$programmeId");
    check('version imprimable', $c === 200 && str_contains($body, 'lt-plan') && $noPhpError($body), "code $c");

    // ================= Étapes et suivi =================
    echo "\n--- Étapes de la semaine et suivi du jour ---\n";
    $csrf = $token($jarA, "etsi_programme&id=$programmeId");
    // Étapes terminées automatiquement, selon le calendrier du défi (plus de case à cocher)
    $doneWeeks = fn(string $body): int => substr_count($body, 'class="lt-etsi-check is-done"');
    [, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId");
    check('étapes : aucune semaine terminée le premier jour, aucun bouton pour cocher',
        $doneWeeks($body) === 0 && !str_contains($body, 'etsi_programme_week') && str_contains($body, 'lt-etsi-check is-current'));
    $createdAt = (string) $value('SELECT created_at FROM etsi_programme WHERE id = :id', ['id' => $programmeId]);
    $db->prepare('UPDATE etsi_programme SET created_at = :d WHERE id = :id')   // commencé il y a 15 jours : semaines 1 et 2 passées
        ->execute(['d' => WhatIfClock::now()->modify('-15 days')->format('Y-m-d H:i:s'), 'id' => $programmeId]);
    [, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId");
    check('étapes : semaines 1 et 2 terminées automatiquement après leurs 7 jours, semaine 3 en cours',
        $doneWeeks($body) === 2 && preg_match_all('/class="lt-etsi-check is-current"/', $body) === 1 && $noPhpError($body), (string) $doneWeeks($body));
    $db->prepare('UPDATE etsi_programme SET created_at = :d WHERE id = :id')->execute(['d' => $createdAt, 'id' => $programmeId]);
    [$c] = httpRequest($jarA, "$base?page=etsi_programme_week", ['csrf_token' => $csrf, 'id' => $programmeId, 'semaine' => '2']);
    [, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId");
    check('étapes : l\'ancienne adresse pour cocher une semaine ne change rien', $doneWeeks($body) === 0, "code $c");
    $suivis = fn(): int => (int) $value('SELECT COUNT(*) FROM etsi_suivi WHERE programme_id = :p', ['p' => $programmeId]);
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId", ['csrf_token' => $csrf, 'poids' => '500', 'eau_l' => '', 'sommeil_h' => '', 'seances' => '', 'humeur' => '', 'note' => '']);
    check('suivi : poids hors limites refusé, rien d\'enregistré', $c === 200 && str_contains($body, 'alert-danger') && $suivis() === 0, "code $c");
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId", ['csrf_token' => $csrf, 'poids' => '', 'eau_l' => '', 'sommeil_h' => '', 'seances' => '', 'humeur' => '', 'note' => '  ']);
    check('suivi vide : refusé avec le message prévu', $c === 200 && $flash($body, 'etsi_p_err_empty') && $suivis() === 0, "code $c");
    [$c] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId", ['csrf_token' => $csrf, 'poids' => '68,2', 'eau_l' => '1.5', 'sommeil_h' => '7.5', 'seances' => '1', 'humeur' => '4', 'note' => '<b>Bonne</b> journée']);
    $entry = $db->query('SELECT poids, eau_l, sommeil_h, seances, humeur, note FROM etsi_suivi WHERE programme_id = ' . $programmeId)->fetch() ?: [];
    check('suivi du jour enregistré (virgule acceptée, balises retirées de la note)', $c === 302 && $suivis() === 1
        && (float) $entry['poids'] === 68.2 && (int) $entry['humeur'] === 4 && $entry['note'] === 'Bonne journée', json_encode($entry, JSON_UNESCAPED_UNICODE));
    httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId", ['csrf_token' => $csrf, 'poids' => '68', 'eau_l' => '2', 'sommeil_h' => '', 'seances' => '', 'humeur' => '', 'note' => '']);
    check('suivi du jour corrigé (une seule journée par jour)', $suivis() === 1 && (float) $value('SELECT eau_l FROM etsi_suivi WHERE programme_id = :p', ['p' => $programmeId]) === 2.0);

    // ================= Programme terminé : journal et nouveau programme =================
    echo "\n--- Programme terminé : journal et nouveau programme ---\n";
    $createdAt = (string) $value('SELECT created_at FROM etsi_programme WHERE id = :id', ['id' => $programmeId]);
    $db->prepare('UPDATE etsi_programme SET created_at = :d WHERE id = :id')   // 6 semaines commencées il y a 60 jours : terminé
        ->execute(['d' => WhatIfClock::now()->modify('-60 days')->format('Y-m-d H:i:s'), 'id' => $programmeId]);
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$programmeId");
    check('programme terminé : encadré de fin, nouveau programme proposé à partir de celui-ci',
        $c === 200 && str_contains($body, 'class="lt-ended') && str_contains($body, "page=etsi_programme_form&amp;from=$programmeId") && $noPhpError($body), "code $c");
    check('programme terminé : rangé dans le journal, toutes les semaines terminées, plus de « semaine en cours »',
        str_contains($body, 'class="lt-log') && substr_count($body, 'class="lt-log-item') === 1
        && $doneWeeks($body) === (int) $value('SELECT duree_semaines FROM etsi_programme WHERE id = :id', ['id' => $programmeId])
        && !preg_match('/class="lt-week[^"]*is-current/', $body) && !str_contains($body, $fr['etsi_this_week']));
    [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme_form&from=$programmeId");
    check('nouveau programme : réponses reprises, dernière pesée du suivi (68 kg) à la place du poids de départ',
        $c === 200 && str_contains($body, 'icofont-refresh')
        && (bool) preg_match('/name="poids"[^>]*value="68"/', $body) && (bool) preg_match('/name="taille"[^>]*value="166"/', $body)
        && (bool) preg_match('/name="allergies\[\]" value="arachides" checked/', $body) && $noPhpError($body), "code $c");
    $jarOther = $jar();
    httpLogin($jarOther, $base, $b['email'], $b['password']);
    [$c, $body] = httpRequest($jarOther, "$base?page=etsi_programme_form&from=$programmeId");
    check('compte B : réponses du programme de A jamais reprises', $c === 200 && !str_contains($body, 'icofont-refresh') && !preg_match('/name="taille"[^>]*value="166"/', $body), "code $c");
    $db->prepare('UPDATE etsi_programme SET created_at = :d WHERE id = :id')->execute(['d' => $createdAt, 'id' => $programmeId]);

    // ================= Accès entre comptes =================
    echo "\n--- Programme d'un autre compte ---\n";
    $jarB = $jar();
    check('connexion du compte de test B', httpLogin($jarB, $base, $b['email'], $b['password']) === 302);
    $csrfB = $token($jarB);
    [$c, , $h] = httpRequest($jarB, "$base?page=etsi_programme&id=$programmeId");
    check('compte B : programme de A non affiché (retour à sa propre page)', $c === 302 && (bool) preg_match('/^Location: index\.php\?page=etsi_programme\s*$/mi', $h), "code $c");
    [$c] = httpRequest($jarB, "$base?page=etsi_programme_print&id=$programmeId");
    check('compte B : version imprimable refusée', $c === 302, "code $c");
    httpRequest($jarB, "$base?page=etsi_programme&id=$programmeId", ['csrf_token' => $csrfB, 'poids' => '90', 'eau_l' => '', 'sommeil_h' => '', 'seances' => '', 'humeur' => '', 'note' => '']);
    httpRequest($jarB, "$base?page=etsi_programme_delete", ['csrf_token' => $csrfB, 'id' => $programmeId]);
    check('compte B : ni suivi, ni suppression sur le programme de A',
        $suivis() === 1 && (int) $value('SELECT COUNT(*) FROM etsi_programme WHERE id = :id', ['id' => $programmeId]) === 1);
    httpRequest($jarA, "$base?page=etsi_programme_delete", ['id' => $programmeId]);
    check('suppression sans jeton CSRF : refusée', (int) $value('SELECT COUNT(*) FROM etsi_programme WHERE id = :id', ['id' => $programmeId]) === 1);
    [$c] = httpRequest($jarA, "$base?page=etsi_programme_delete", ['csrf_token' => $csrf, 'id' => $programmeId]);
    check('suppression par son propriétaire, suivi supprimé avec le programme', $c === 302
        && (int) $value('SELECT COUNT(*) FROM etsi_programme WHERE id = :id', ['id' => $programmeId]) === 0 && $suivis() === 0);

    // ================= Préparation par Gemini (serveur simulé) =================
    if (is_file($envFile)) {
        echo "\n(config/etsi.env existe déjà : les tests avec le serveur Gemini simulé sont sautés pour ne pas toucher à vos réglages)\n";
    } else {
        echo "\n--- Programme préparé par Gemini (serveur simulé) ---\n";
        $mock = startMockGemini(['cle-test-http']);
        file_put_contents($envFile, "# Fichier temporaire des tests automatiques (tests/etsi/programme_http_test.php), supprimé à la fin\n"
            . "GEMINI_API_KEY=cle-test-http\nGEMINI_BASE_URL={$mock['url']}\nGEMINI_MODEL=modele-a\nGEMINI_FALLBACK_MODELS=modele-b\nGEMINI_TIMEOUT=20\n");
        $envCreated = true;
        // Réponse simulée : un programme valide pour ces réponses (même structure que celui des règles)
        $questions = require WI_TESTS_MODULE . '/config/coach_questions.php';
        $offline = new ProgrammeGenerator($db, $fr, 'fr', $questions, new GeminiClient(new GeminiConfig([], [])));
        $fixture = $offline->build($a['id'], $parsed, 6, false)['programme'];
        unset($fixture['mode'], $fixture['verifications']);
        mockQueue($mock, [['answer' => $fixture]]);
        [$c, , $h] = httpRequest($jarA, "$base?page=etsi_programme_form", ['csrf_token' => $token($jarA), 'ai' => '1'] + $post);
        $id = $createdId($h);
        $requests = mockRequests($mock);
        check('Gemini demandé : programme créé', $c === 302 && $id > 0, "code $c");
        check('programme de Gemini enregistré après vérification', $id > 0 && $value('SELECT modele FROM etsi_programme WHERE id = :id', ['id' => $id]) === 'modele-a');
        $json = json_encode($requests[0]['body'] ?? [], JSON_UNESCAPED_UNICODE);
        check('une demande envoyée, sans le nom ni l\'e-mail du compte', count($requests) === 1 && !str_contains($json, $a['email']) && !str_contains($json, 'Test What-If'));
        [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$id");
        check('page du programme : message « préparé avec Gemini, vérifié par LabTrack »', $c === 200 && $flash($body, 'etsi_f_ready_ai') && $noPhpError($body), "code $c");
        mockQueue($mock, [['status' => 400, 'message' => 'Request contains an invalid argument.']]);
        [$c, , $h] = httpRequest($jarA, "$base?page=etsi_programme_form", ['csrf_token' => $token($jarA), 'ai' => '1'] + $post);
        $id = $createdId($h);
        check('Gemini en erreur : programme des règles enregistré à la place', $c === 302 && $id > 0
            && $value('SELECT modele FROM etsi_programme WHERE id = :id', ['id' => $id]) === 'regles', "code $c");
        [$c, $body] = httpRequest($jarA, "$base?page=etsi_programme&id=$id");
        check('page du programme : repli expliqué à l\'utilisateur', $c === 200 && $flash($body, 'etsi_f_ready_fallback'), "code $c");
        @unlink($envFile);
        $envCreated = false;
    }

    // ================= Backoffice =================
    echo "\n--- Backoffice du module ---\n";
    [$c, $body] = httpRequest($jarA, "$base?page=admin_etsi");
    check('patient : backoffice refusé (403)', $c === 403, "code $c");
    $jarAdmin = $jar();
    check('connexion du compte administrateur de test', httpLogin($jarAdmin, $base, $admin['email'], $admin['password']) === 302);
    [$c, $body] = httpRequest($jarAdmin, "$base?page=admin_etsi");
    check('tableau de bord affiché sans erreur PHP', $c === 200 && str_contains($body, htmlspecialchars($fr['etsi_admin_title'], ENT_QUOTES, 'UTF-8')) && $noPhpError($body), "code $c");
    check('parties « assistant » et « programmes » avec leurs indicateurs',
        substr_count($body, 'class="lt-admin-title"') === 2 && substr_count($body, 'class="kpi-grid"') === 2 && str_contains($body, 'what-if-admin.css'));
    $configured = GeminiConfig::load()->isConfigured();
    check('état de Gemini affiché (' . ($configured ? 'clé présente' : 'clé absente') . ')',
        str_contains($body, $configured ? 'alert alert-success' : 'alert alert-warning'));
    foreach (['admin_etsi&q=lait&sort=kcal', 'admin_etsi_categorie', 'admin_etsi_aliment'] as $page) {
        [$c, $body] = httpRequest($jarAdmin, "$base?page=$page");
        check("$page : affichée sans erreur PHP", $c === 200 && $noPhpError($body), "code $c");
    }
} finally {
    if ($envCreated) {
        @unlink($envFile);
    }
    deleteTestUsers($db, [$a['id'], $b['id'], $admin['id']]);
    foreach ($jars as $file) {
        @unlink($file);
    }
}

echo "\n--- Nettoyage et journaux ---\n";
check('fichier .env temporaire supprimé', !$envCreated || !is_file($envFile));
$left = (int) $value('SELECT COUNT(*) FROM utilisateur WHERE id IN (:a, :b, :c)', ['a' => $a['id'], 'b' => $b['id'], 'c' => $admin['id']])
      + (int) $value('SELECT COUNT(*) FROM etsi_programme WHERE user_id IN (:a, :b)', ['a' => $a['id'], 'b' => $b['id']]);
check('comptes de test supprimés avec leurs programmes', $left === 0, "$left lignes restantes");
$errors = newLogErrors($logs);
check('journaux d\'Apache et de PHP : aucune nouvelle erreur', !$errors, implode("\n", $errors));
finish();
