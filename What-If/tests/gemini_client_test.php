<?php
/**
 * What-If/tests/gemini_client_test.php - réglages et client Gemini (GeminiConfig, GeminiClient) face au serveur simulé.
 *
 * Sans base de données ni Apache. Vérifie la demande envoyée (clé dans l'en-tête, consignes, conversation en
 * plusieurs tours, JSON imposé par le schéma, réflexion) et chaque cas d'erreur : limite par minute, quota du jour
 * (clé suivante, puis paire modèle + clé retenue jusqu'à la fin du délai), modèle saturé (modèle de secours sans attendre),
 * clé refusée, modèle introuvable, réflexion non prise en charge,
 * demande bloquée, réponse coupée ou illisible, région non prise en charge, délai dépassé.
 *
 * Lancer : php What-If/tests/gemini_client_test.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';
define('WHATIF_PATH', WI_TESTS_MODULE);
define('LABTRACK_PATH', WI_TESTS_ROOT);
require_once WI_TESTS_MODULE . '/backend/services/GeminiClient.php';

$mock = startMockGemini(['cle-test-1', 'cle-test-2']);
$schema = ['type' => 'OBJECT', 'properties' => ['reponse' => ['type' => 'STRING']], 'required' => ['reponse'], 'propertyOrdering' => ['reponse']];
$answer = fn(string $text) => ['answer' => ['reponse' => $text]];

/** Client relié au serveur simulé (modèle principal « modele-a », secours « modele-b »), avec ou sans fichier de pauses */
$client = function (array $keys = ['cle-test-1'], array $values = [], ?string $pauseFile = null) use ($mock): GeminiClient {
    return new GeminiClient(new GeminiConfig($values + [
        'GEMINI_BASE_URL' => $mock['url'], 'GEMINI_MODEL' => 'modele-a', 'GEMINI_FALLBACK_MODELS' => 'modele-b',
        'GEMINI_THINKING_LEVEL' => 'low', 'GEMINI_TIMEOUT' => '20',
    ], $keys), $pauseFile);
};

/** Appel : [résultat, null] ou [null, GeminiException] */
$call = function (GeminiClient $c, ?array $turns = null, array $options = []) use ($schema): array {
    try {
        return [$c->generateJson('Consignes de test', $turns ?? [['role' => 'user', 'text' => 'Bonjour']], $schema, $options), null];
    } catch (GeminiException $e) {
        return [null, $e];
    }
};
$models = fn(array $requests): string => implode(',', array_column($requests, 'model'));

// ================= Réglages =================
echo "--- Réglages (GeminiConfig) ---\n";
$none = new GeminiConfig([], []);
check('sans clé : non configuré', !$none->isConfigured());
check('modèles par défaut : gemini-flash-latest puis gemini-flash-lite-latest',
    $none->models() === ['gemini-flash-latest', 'gemini-flash-lite-latest'], implode(',', $none->models()));
check('adresse par défaut : API officielle de Google', $none->baseUrl() === 'https://generativelanguage.googleapis.com', $none->baseUrl());
check('adresse d\'un autre site refusée (retour à Google)',
    (new GeminiConfig(['GEMINI_BASE_URL' => 'https://exemple.com'], []))->baseUrl() === 'https://generativelanguage.googleapis.com');
check('adresse locale acceptée (serveur simulé des tests)', (new GeminiConfig(['GEMINI_BASE_URL' => $mock['url']], []))->baseUrl() === $mock['url']);
check('nom de modèle invalide ignoré', (new GeminiConfig(['GEMINI_MODEL' => 'mauvais modèle !'], []))->model() === 'gemini-flash-latest');
check('changement de modèle : « models/gemini-2.5-flash » accepté',
    (new GeminiConfig(['GEMINI_MODEL' => 'models/gemini-2.5-flash', 'GEMINI_FALLBACK_MODELS' => 'gemini-2.5-flash, x y'], []))->models() === ['gemini-2.5-flash']);
check('réflexion « off » : aucun réglage envoyé', (new GeminiConfig(['GEMINI_THINKING_LEVEL' => 'off'], []))->thinkingLevel() === null);
check('délai borné entre 5 et 300 s', (new GeminiConfig(['GEMINI_TIMEOUT' => '1'], []))->timeout() === 5
    && (new GeminiConfig(['GEMINI_TIMEOUT' => '9999'], []))->timeout() === 300);
check('clés sans doublon ni vide', (new GeminiConfig([], ['a', ' b ', 'a', '']))->keys() === ['a', 'b']);

[, $e] = $call(new GeminiClient($none));
check('appel sans clé : erreur not_configured, aucune demande envoyée', $e?->codeName === 'not_configured' && mockRequests($mock) === []);

// ================= Demande envoyée =================
echo "\n--- Demande envoyée à Gemini ---\n";
mockQueue($mock, [$answer('Salut')]);
$turns = [['role' => 'model', 'text' => 'ignoré (avant le premier message)'], ['role' => 'user', 'text' => 'Q1'], ['role' => 'user', 'text' => 'Q1 bis'],
          ['role' => 'assistant', 'text' => 'R1'], ['role' => 'user', 'text' => '  '], ['role' => 'user', 'text' => 'Q2']];
[$r, $e] = $call($client(), $turns, ['maxOutputTokens' => 1024]);
$req = mockRequests($mock)[0] ?? [];
$body = $req['body'] ?? [];
check('réponse lue : données, modèle et jetons', $r !== null && $r['data'] === ['reponse' => 'Salut'] && $r['model'] === 'modele-a' && $r['tokens'] === 42,
    $e ? $e->getMessage() : json_encode($r));
check('clé envoyée dans l\'en-tête x-goog-api-key, jamais dans l\'adresse', ($req['key'] ?? null) === 0 && ($req['key_in_url'] ?? true) === false);
check('corps en JSON', str_starts_with((string) ($req['content_type'] ?? ''), 'application/json'), (string) ($req['content_type'] ?? ''));
check('consignes séparées (systemInstruction)', ($body['systemInstruction']['parts'][0]['text'] ?? '') === 'Consignes de test');
$roles = array_column($body['contents'] ?? [], 'role');
check('conversation : rôles user / model alternés, tours vides retirés, début par l\'utilisateur', $roles === ['user', 'model', 'user'], implode(',', $roles));
check('messages consécutifs du même rôle réunis', ($body['contents'][0]['parts'][0]['text'] ?? '') === "Q1\n\nQ1 bis");
$gen = $body['generationConfig'] ?? [];
check('JSON imposé : responseMimeType et responseSchema', ($gen['responseMimeType'] ?? '') === 'application/json' && ($gen['responseSchema'] ?? null) === $schema);
check('réflexion et longueur maximale envoyées', ($gen['thinkingConfig']['thinkingLevel'] ?? '') === 'low' && ($gen['maxOutputTokens'] ?? 0) === 1024);

mockQueue($mock, [['text' => "```json\n{\"reponse\": \"dans un bloc\"}\n```"]]);
[$r] = $call($client());
check('JSON entouré d\'un bloc ```json : lu quand même', ($r['data']['reponse'] ?? '') === 'dans un bloc');

mockQueue($mock);
[, $e] = $call($client(), [['role' => 'user', 'text' => 'Q'], ['role' => 'model', 'text' => 'R']]);
check('dernier tour du modèle : invalid_request, aucune demande', $e?->codeName === 'invalid_request' && mockRequests($mock) === []);

// ================= Limites et pannes =================
echo "\n--- Limites, quotas et pannes ---\n";
mockQueue($mock, [mock429(false, '1s'), $answer('après attente')]);
$t0 = microtime(true);
[$r, $e] = $call($client());
$req = mockRequests($mock);
check('trop de demandes par minute (429 + RetryInfo 1 s) : attente puis nouvel essai réussi',
    ($r['data']['reponse'] ?? '') === 'après attente' && count($req) === 2 && microtime(true) - $t0 >= 1.0, $e ? $e->getMessage() : $models($req));

mockQueue($mock, [mock429(true, '3600s'), $answer('clé 2')]);
[$r, $e] = $call($client(['cle-test-1', 'cle-test-2']));
$req = mockRequests($mock);
check('quota du jour épuisé (QuotaFailure PerDay) : clé suivante, même modèle', ($r['data']['reponse'] ?? '') === 'clé 2'
    && array_column($req, 'key') === [0, 1] && $models($req) === 'modele-a,modele-a', $e ? $e->getMessage() : json_encode(array_column($req, 'key')));

mockQueue($mock, [mock429(true, '3600s'), mock429(true, '3600s')]);
[, $e] = $call($client(['cle-test-1']));
check('quota du jour épuisé sur tous les modèles : erreur quota avec délai', $e?->codeName === 'quota' && $e->retryAfter === 3600, $e?->getMessage() ?? 'aucune erreur');

mockQueue($mock, [['status' => 503], $answer('secours')]);
$t0 = microtime(true);
[$r, $e] = $call($client());
$req = mockRequests($mock);
check('modèle saturé (503) : modèle de secours tout de suite, sans attente', ($r['data']['reponse'] ?? '') === 'secours' && $r['model'] === 'modele-b'
    && $models($req) === 'modele-a,modele-b' && microtime(true) - $t0 < 1.0, $e ? $e->getMessage() : $models($req));

mockQueue($mock, [['status' => 503], ['status' => 503], $answer('après attente')]);
$t0 = microtime(true);
[$r, $e] = $call($client());
$req = mockRequests($mock);
check('dernier modèle saturé (503) : nouvel essai du même modèle après une attente', ($r['data']['reponse'] ?? '') === 'après attente'
    && $models($req) === 'modele-a,modele-b,modele-b' && microtime(true) - $t0 >= 1.0, $e ? $e->getMessage() : $models($req));

mockQueue($mock, [['status' => 404, 'message' => 'models/modele-a is not found'], $answer('modèle b')]);
[$r] = $call($client());
check('modèle introuvable (404) : modèle de secours', ($r['model'] ?? '') === 'modele-b' && $models(mockRequests($mock)) === 'modele-a,modele-b');

mockQueue($mock, [['status' => 400, 'message' => 'Thinking level is not supported for this model.'], $answer('sans réflexion')]);
[$r] = $call($client());
$req = mockRequests($mock);
check('réglage de réflexion refusé : même demande sans thinkingConfig', ($r['data']['reponse'] ?? '') === 'sans réflexion' && count($req) === 2
    && !isset($req[1]['body']['generationConfig']['thinkingConfig']) && isset($req[0]['body']['generationConfig']['thinkingConfig']));

// ================= Quota du jour retenu =================
echo "\n--- Quota du jour retenu entre deux demandes ---\n";
$pauseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wi_pauses_' . bin2hex(random_bytes(4)) . '.json';
$pauses = fn(): array => json_decode((string) @file_get_contents($pauseFile), true) ?: [];
mockQueue($mock, [mock429(true, '3600s'), $answer('secours')]);
[$r] = $call($client(['cle-test-1'], [], $pauseFile));
check('quota du jour du modèle principal épuisé : modèle de secours', ($r['model'] ?? '') === 'modele-b' && $models(mockRequests($mock)) === 'modele-a,modele-b');
mockQueue($mock, [$answer('direct')]);
[$r] = $call($client(['cle-test-1'], [], $pauseFile));
check('demande suivante : modèle principal sauté jusqu\'à la fin du délai, secours interrogé directement',
    ($r['data']['reponse'] ?? '') === 'direct' && $models(mockRequests($mock)) === 'modele-b');
$saved = (string) @file_get_contents($pauseFile);
check('pause retenue : une empreinte et une heure de fin (environ 1 h), jamais la clé',
    count($pauses()) === 1 && abs((int) current($pauses()) - time() - 3600) <= 5 && !str_contains($saved, 'cle-test-1'), $saved);
mockQueue($mock, [$answer('autre clé')]);
$call($client(['cle-test-2'], [], $pauseFile));
check('une autre clé n\'est pas concernée par la pause', $models(mockRequests($mock)) === 'modele-a');
mockQueue($mock, [mock429(true, '30s'), $answer('court')]);
$call($client(['cle-test-2'], [], $pauseFile));
check('quota épuisé pour moins d\'une minute : pas retenu', $models(mockRequests($mock)) === 'modele-a,modele-b' && count($pauses()) === 1);
mockQueue($mock, [mock429(true, '3600s')]);
[, $e] = $call($client(['cle-test-1'], [], $pauseFile));
check('modèle de secours épuisé à son tour : erreur quota', $e?->codeName === 'quota' && $models(mockRequests($mock)) === 'modele-b' && count($pauses()) === 2);
mockQueue($mock, [$answer('reprise')]);
[$r] = $call($client(['cle-test-1'], [], $pauseFile));
check('tout est en pause : les modèles sont quand même essayés (aucun refus sans demande)',
    ($r['data']['reponse'] ?? '') === 'reprise' && $models(mockRequests($mock)) === 'modele-a');
check('modèle qui répond de nouveau : sa pause est oubliée', count($pauses()) === 1);
@unlink($pauseFile);

// ================= Clés refusées =================
echo "\n--- Clés refusées ---\n";
mockQueue($mock);
[, $e] = $call($client(['cle-inconnue']));
check('clé refusée (400 API_KEY_INVALID) : erreur invalid_key sans nouvel essai', $e?->codeName === 'invalid_key' && count(mockRequests($mock)) === 1);
check('la clé n\'apparaît jamais dans le message d\'erreur', $e !== null && !str_contains($e->getMessage(), 'cle-inconnue'));
mockQueue($mock, [$answer('deuxième clé')]);
[$r] = $call($client(['cle-inconnue', 'cle-test-1']));
check('première clé refusée, deuxième acceptée', ($r['data']['reponse'] ?? '') === 'deuxième clé' && array_column(mockRequests($mock), 'key') === [false, 0]);

// ================= Réponses refusées ou illisibles =================
echo "\n--- Réponses bloquées, coupées ou illisibles ---\n";
mockQueue($mock, [['blocked' => 'SAFETY']]);
[, $e] = $call($client());
check('demande bloquée (promptFeedback) : erreur blocked, sans nouvel essai', $e?->codeName === 'blocked' && count(mockRequests($mock)) === 1);
mockQueue($mock, [['finish' => 'SAFETY']]);
[, $e] = $call($client());
check('réponse arrêtée pour sécurité (finishReason SAFETY) : erreur blocked', $e?->codeName === 'blocked');
mockQueue($mock, [['text' => 'pas du JSON'], ['finish' => 'MAX_TOKENS'], $answer('lisible')]);
[$r, $e] = $call($client());
check('réponse illisible puis coupée : modèle de secours', ($r['data']['reponse'] ?? '') === 'lisible' && $models(mockRequests($mock)) === 'modele-a,modele-a,modele-b',
    $e ? $e->getMessage() : '');
mockQueue($mock, [['text' => 'x'], ['text' => 'y'], ['text' => 'z'], ['text' => 'w']]);
[, $e] = $call($client());
check('réponses toujours illisibles : erreur bad_response', $e?->codeName === 'bad_response');
mockQueue($mock, [['status' => 400, 'message' => 'User location is not supported for the API use.']]);
[, $e] = $call($client());
check('région non prise en charge : erreur region', $e?->codeName === 'region' && count(mockRequests($mock)) === 1);
mockQueue($mock, [['status' => 400, 'message' => 'Invalid JSON payload received.']]);
[, $e] = $call($client());
check('demande invalide (400) : erreur invalid_request sans nouvel essai', $e?->codeName === 'invalid_request' && count(mockRequests($mock)) === 1);

// ================= Délai dépassé (en dernier : le serveur simulé reste occupé) =================
echo "\n--- Réponse trop lente ---\n";
mockQueue($mock, [['delay' => 4] + $answer('trop tard'), ['delay' => 4] + $answer('trop tard')]);
$t0 = microtime(true);
[, $e] = $call($client(), null, ['timeout' => 2, 'deadline' => 5]);
$elapsed = microtime(true) - $t0;
check('réponse trop lente : erreur timeout dans le délai maximal', $e?->codeName === 'timeout' && $elapsed < 7, ($e?->codeName ?? 'aucune erreur') . sprintf(' en %.1f s', $elapsed));
mockIdle($mock);
finish();
