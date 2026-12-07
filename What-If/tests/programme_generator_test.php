<?php
/**
 * What-If/tests/programme_generator_test.php - préparation d'un programme bien-être (ProgrammeGenerator) avec la
 * base locale du projet (catalogue d'aliments) et le serveur Gemini simulé.
 *
 * Vérifie : programme des règles LabTrack (structure, aliments à éviter absents, langue), programme de Gemini accepté
 * après vérification par PHP, seconde chance quand Gemini se trompe (calories, structure), repli sur les règles quand
 * la correction échoue, quand Gemini renvoie une erreur ou sans clé, point à vérifier signalé, limite de 5 programmes
 * Gemini par jour, demande anonyme (réponses au formulaire seulement), contrôle des aliments à éviter.
 * Un compte de test (…@example.test) est créé puis supprimé avec ses appels.
 *
 * Lancer : php What-If/tests/programme_generator_test.php   (MySQL démarré)
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$db = testDb();
require_once WI_TESTS_MODULE . '/backend/services/ProgrammeGenerator.php';

$mock = startMockGemini(['cle-test-1']);
$questions = require WI_TESTS_MODULE . '/config/coach_questions.php';

/** Textes de l'interface, assemblés comme par AuthController::translationsFor (projet, puis module) */
$texts = fn(string $l): array => (require WI_TESTS_ROOT . "/config/lang/$l.php") + (require WI_TESTS_MODULE . "/config/lang/$l.php");
$client = fn(array $keys = ['cle-test-1']): GeminiClient => new GeminiClient(new GeminiConfig([
    'GEMINI_BASE_URL' => $mock['url'], 'GEMINI_MODEL' => 'modele-a', 'GEMINI_FALLBACK_MODELS' => 'modele-b', 'GEMINI_TIMEOUT' => '20',
], $keys));
$generator = fn(string $lang = 'fr', ?GeminiClient $gemini = null): ProgrammeGenerator
    => new ProgrammeGenerator($db, $texts($lang), $lang, $questions, $gemini ?? $client());

// Réponses au formulaire, telles que ProgrammeController::readForm les enregistre
$answers = ['age' => '29', 'genre' => 'femme', 'grossesse' => 'non', 'poids' => '68.5', 'taille' => '166', 'objectif' => 'forme',
    'coucher' => '23:30', 'lever' => '07:00', 'eau' => '1.2', 'activite' => 'legere', 'niveau' => 'debutant', 'jours_sport' => '3',
    'duree_seance' => '30', 'salle' => 'non', 'equipement' => 'tapis de sol', 'assis' => '8', 'tabac' => 'non', 'regime' => 'halal',
    'repas' => '3', 'allergies' => 'arachides', 'intolerances' => 'lactose', 'detestes' => 'thon', 'blessures' => 'genou',
    'maladies' => '', 'medicaments' => '', 'tca' => 'non', 'climat' => 'chaud', 'duree' => '6'];
$duree = 6;
$avoidPattern = '/arachides grillées|yaourt|leben|ricotta|lait demi|thon/u';   // aliments du catalogue à éviter pour ce profil

$nutrition = fn(array $p): string => mb_strtolower(json_encode($p['nutrition'] ?? [], JSON_UNESCAPED_UNICODE));
$sentOf = fn(array $request): array => json_decode((string) ($request['body']['contents'][0]['parts'][0]['text'] ?? ''), true) ?: [];
$lastCall = function (int $user) use ($db): array {
    $stmt = $db->prepare('SELECT type, statut, modele FROM etsi_ia_appel WHERE user_id = :u ORDER BY id DESC LIMIT 1');
    $stmt->execute(['u' => $user]);
    return $stmt->fetch() ?: [];
};

$user = createTestUser($db);
$U = $user['id'];
try {
    // ================= Règles LabTrack =================
    echo "--- Programme des règles LabTrack (sans Gemini) ---\n";
    mockQueue($mock);
    $rules = $generator()->build($U, $answers, $duree, false);
    $p = $rules['programme'];
    check('modèle « regles », pas de repli', $rules['modele'] === 'regles' && $rules['fallback'] === false);
    check('7 jours de repas, 3 repas par jour', count($p['nutrition']['jours'] ?? []) === 7
        && count(array_filter($p['nutrition']['jours'], fn($d) => count($d['repas'] ?? []) === 3)) === 7);
    check('7 jours de sport, dont 3 jours d\'entraînement', count($p['sport']['jours'] ?? []) === 7
        && count(array_filter($p['sport']['jours'], fn($d) => empty($d['repos']))) === 3);
    check('6 semaines numérotées à partir de 1', array_column($p['semaines'] ?? [], 'semaine') === range(1, 6));
    check('estimations calculées par PHP (1950 kcal par jour pour ce profil)', $rules['estimations']['kcal'] === 1950 && $rules['estimations']['show_calories'] === true);
    $problems = $generator()->check($p, $answers, $duree);
    check('vérification PHP : calories de chaque jour à 10 % près, aucun aliment à éviter', $problems === [] && ($p['verifications'] ?? null) === [],
        implode(' | ', $problems));
    check('aucun aliment à éviter dans les repas (arachides, produits laitiers, thon)', !preg_match($avoidPattern, $nutrition($p)));
    check('aucune demande envoyée à Gemini', mockRequests($mock) === []);
    $ar = $generator('ar')->build($U, $answers, $duree, false)['programme'];
    check('interface en arabe : programme des règles en arabe', (bool) preg_match('/\p{Arabic}/u', (string) ($ar['nutrition']['jours'][0]['jour'] ?? ''))
        && (bool) preg_match('/\p{Arabic}/u', (string) ($ar['resume'] ?? '')));

    // ================= Gemini : programme accepté =================
    echo "\n--- Programme rédigé par Gemini, vérifié par PHP ---\n";
    $fixture = $p;   // réponse simulée de Gemini : même structure que le programme des règles
    unset($fixture['mode'], $fixture['verifications']);
    mockQueue($mock, [['answer' => $fixture]]);
    $ai = $generator()->build($U, $answers, $duree, true);
    $requests = mockRequests($mock);
    check('programme de Gemini accepté (modèle noté, pas de repli)', $ai['modele'] === 'modele-a' && $ai['fallback'] === false, $ai['modele']);
    check('programme marqué « ia », sans point à vérifier', ($ai['programme']['mode'] ?? '') === 'ia' && ($ai['programme']['verifications'] ?? null) === []);
    check('une seule demande envoyée', count($requests) === 1, (string) count($requests));
    $body = $requests[0]['body'] ?? [];
    $sent = $sentOf($requests[0] ?? []);
    check('demande : profil, estimations, durée, repas par jour, langue, catalogue',
        array_keys($sent) === ['profile', 'estimates', 'duration_weeks', 'meals_per_day', 'language', 'foods']
        && $sent['duration_weeks'] === 6 && $sent['meals_per_day'] === 3 && $sent['language'] === 'French' && $sent['estimates']['kcal'] === 1950);
    check('demande : seulement les réponses au formulaire',
        array_diff(array_keys($sent['profile'] ?? []), array_merge(array_keys($questions), ['duree'])) === [] && count($sent['profile'] ?? []) === count($answers));
    check('demande : choix traduits, avec leur valeur', ($sent['profile']['genre'] ?? '') === ($texts('fr')['etsi_o_genre_femme'] ?? '?') . ' (femme)',
        (string) ($sent['profile']['genre'] ?? ''));
    $json = json_encode($body, JSON_UNESCAPED_UNICODE);
    check('demande : ni le nom, ni l\'e-mail, ni l\'identifiant du compte',
        !str_contains($json, $user['email']) && !str_contains($json, 'Test What-If') && !preg_match('/"(user_id|userId|email)"\s*:/', $json));
    $foods = mb_strtolower(json_encode($sent['foods'] ?? [], JSON_UNESCAPED_UNICODE));
    check('catalogue envoyé sans les aliments à éviter', count($sent['foods'] ?? []) > 20 && !preg_match($avoidPattern, $foods), count($sent['foods'] ?? []) . ' aliments');
    check('demande : schéma du programme imposé, réponse longue autorisée',
        ($body['generationConfig']['responseSchema'] ?? null) === $generator()->schema() && ($body['generationConfig']['maxOutputTokens'] ?? 0) === 32000);
    $call = $lastCall($U);
    check('journal : appel « programme » réussi', ($call['type'] ?? '') === 'programme' && $call['statut'] === 'ok' && $call['modele'] === 'modele-a', json_encode($call));

    // ================= Gemini : seconde chance =================
    echo "\n--- Seconde chance quand Gemini se trompe ---\n";
    $badKcal = $fixture;
    foreach ($badKcal['nutrition']['jours'][0]['repas'] as $i => $meal) {
        $badKcal['nutrition']['jours'][0]['repas'][$i]['kcal'] = (int) $meal['kcal'] * 2;
    }
    mockQueue($mock, [['answer' => $badKcal], ['answer' => $fixture]]);
    $fixed = $generator()->build($U, $answers, $duree, true);
    $requests = mockRequests($mock);
    $second = array_map(fn($t) => [$t['role'] ?? '', $t['parts'][0]['text'] ?? ''], $requests[1]['body']['contents'] ?? []);
    check('calories du jour 1 doublées : deuxième demande avec le problème à corriger',
        count($requests) === 2 && array_column($second, 0) === ['user', 'model', 'user'] && str_contains($second[2][1] ?? '', 'day 1 totals'),
        count($requests) . ' demandes');
    check('programme corrigé accepté', $fixed['modele'] === 'modele-a' && !$fixed['fallback'] && $fixed['programme']['verifications'] === []);

    $short = $fixture;
    array_pop($short['nutrition']['jours']);
    mockQueue($mock, [['answer' => $short], ['answer' => $short]]);
    $fallback = $generator()->build($U, $answers, $duree, true);
    $requests = mockRequests($mock);
    check('6 jours de repas au lieu de 7, deux fois : programme des règles à la place',
        $fallback['modele'] === 'regles' && $fallback['fallback'] === true && count($requests) === 2, $fallback['modele']);
    check('la correction demandée cite le problème',
        str_contains(json_encode($requests[1]['body']['contents'] ?? [], JSON_UNESCAPED_UNICODE), 'nutrition.jours must contain exactly 7 days'));
    check('journal : échec noté (« bad_response »)', ($lastCall($U)['statut'] ?? '') === 'bad_response');
    check('programme de repli complet', count($fallback['programme']['nutrition']['jours'] ?? []) === 7 && count($fallback['programme']['semaines'] ?? []) === 6);

    $peanuts = $fixture;
    $peanuts['nutrition']['jours'][2]['repas'][0]['plat'] = 'Bol de flocons d\'avoine aux arachides grillées';
    mockQueue($mock, [['answer' => $peanuts], ['answer' => $peanuts]]);
    $flagged = $generator()->build($U, $answers, $duree, true);
    check('aliment à éviter encore présent après la correction : programme gardé avec le point à vérifier',
        $flagged['modele'] === 'modele-a' && preg_grep('/arachides/u', $flagged['programme']['verifications'] ?? []) !== [],
        json_encode($flagged['programme']['verifications'] ?? [], JSON_UNESCAPED_UNICODE));

    // ================= Gemini indisponible =================
    echo "\n--- Repli sur les règles ---\n";
    mockQueue($mock, [['status' => 400, 'message' => 'Request contains an invalid argument.']]);
    $error = $generator()->build($U, $answers, $duree, true);
    check('erreur de Gemini : programme des règles, repli signalé', $error['modele'] === 'regles' && $error['fallback'] === true && count(mockRequests($mock)) === 1);
    check('journal : erreur notée avec son code', ($lastCall($U)['statut'] ?? '') === 'invalid_request');
    mockQueue($mock);
    $none = $generator('fr', new GeminiClient(new GeminiConfig(['GEMINI_BASE_URL' => $mock['url']], [])))->build($U, $answers, $duree, true);
    check('sans clé Gemini : programme des règles, repli signalé, aucune demande', $none['modele'] === 'regles' && $none['fallback'] === true && mockRequests($mock) === []);
    mockQueue($mock, [['status' => 400, 'message' => 'Request contains an invalid argument.']]);
    $generator('ar')->build($U, $answers, $duree, true);
    $sent = $sentOf(mockRequests($mock)[0] ?? []);
    check('interface en arabe : programme demandé en arabe standard, choix traduits',
        ($sent['language'] ?? '') === 'Arabic (Modern Standard Arabic)' && ($sent['profile']['genre'] ?? '') === ($texts('ar')['etsi_o_genre_femme'] ?? '?') . ' (femme)');

    $done = ConversationService::callsToday($db, $U, 'programme');
    for ($i = $done; $i < ProgrammeGenerator::AI_PER_DAY; $i++) {
        ConversationService::logCall($db, $U, 'programme', 'ok', 'modele-a', microtime(true), 0);
    }
    mockQueue($mock);
    $limited = $generator()->build($U, $answers, $duree, true);
    check("limite de 5 programmes Gemini par jour ($done préparés pendant le test, complétés jusqu'à 5) : règles, aucune demande",
        $limited['modele'] === 'regles' && $limited['fallback'] === true && mockRequests($mock) === []);

    // ================= Aliments à éviter =================
    echo "\n--- Contrôle des aliments à éviter ---\n";
    $g = $generator();
    $plan = fn(string $dish): array => ['nutrition' => ['jours' => [['jour' => 'Lundi', 'repas' => [['moment' => 'Déjeuner', 'plat' => $dish, 'kcal' => 0]]]]]];
    $avoid = fn(string $dish, array $changes = []): array => array_values(preg_grep('/must avoid/', $g->check($plan($dish), $changes + $answers, $duree)));
    check('intolérance au lactose : « yaourt » refusé (allergène du catalogue)', $avoid('Yaourt nature et fruits') !== []);
    check('aliment évité « thon » : refusé dans « salade de thon »', $avoid('Salade de thon') !== []);
    check('« thon » n\'est pas cherché à l\'intérieur d\'un autre mot (« marathon »)', $avoid('Collation avant le marathon') === []);
    check('« aucun » dans les allergies : rien à éviter', $avoid('Arachides grillées', ['allergies' => 'aucun', 'intolerances' => '', 'detestes' => '']) === []);
    check('plusieurs aliments séparés par « et » : chacun est contrôlé',
        $avoid('Omelette aux épinards', ['allergies' => '', 'intolerances' => '', 'detestes' => 'courgette et épinards']) !== []);
} finally {
    deleteTestUsers($db, [$U]);
}

echo "\n--- Nettoyage ---\n";
$stmt = $db->prepare('SELECT (SELECT COUNT(*) FROM utilisateur WHERE id = :a) + (SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :b)');
$stmt->execute(['a' => $U, 'b' => $U]);
check('compte de test supprimé avec ses appels', (int) $stmt->fetchColumn() === 0);
finish();
