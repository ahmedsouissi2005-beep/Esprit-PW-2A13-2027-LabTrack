<?php
/**
 * What-If/tests/mock_gemini.php - serveur Gemini simulé, pour les tests automatiques uniquement.
 *
 * Lancé par les tests (startMockGemini dans lib.php) avec le serveur intégré de PHP :
 *     php -S 127.0.0.1:<port> What-If/tests/mock_gemini.php
 * Ce fichier refuse tout autre mode d'exécution, et le dossier tests/ est fermé à Apache par son .htaccess.
 * L'application ne l'utilise que si GEMINI_BASE_URL désigne une adresse locale (réglage réservé aux tests).
 *
 * Il reproduit l'API REST generateContent (v1beta) : même adresse, clé dans l'en-tête x-goog-api-key, mêmes
 * formats de réponse et d'erreur (429 avec RetryInfo ou QuotaFailure, 400 API_KEY_INVALID, 404, 503,
 * promptFeedback.blockReason, finishReason...).
 *  - Les tests préparent les réponses à l'avance : file d'attente WI_MOCK_DIR/queue.json, une entrée par demande :
 *      {"answer": {...}}                 réponse 200 dont le texte est cet objet en JSON
 *      {"text": "...", "finish": "STOP"} réponse 200 avec ce texte brut (JSON invalide, bloc ```json...)
 *      {"finish": "MAX_TOKENS"}          réponse 200 coupée ou bloquée (SAFETY...)
 *      {"blocked": "SAFETY"}             demande refusée (promptFeedback.blockReason)
 *      {"status": 429, "message": "...", "details": [...], "retry_after": 1}   erreur au format de Google
 *      "delay": n                        (avec n'importe quelle entrée) attente de n secondes avant de répondre
 *  - Chaque demande reçue est notée dans WI_MOCK_DIR/requests.jsonl : modèle, numéro de la clé utilisée
 *    (jamais sa valeur), corps JSON.
 *  - Une clé absente de WI_MOCK_KEYS reçoit l'erreur 400 API_KEY_INVALID, comme chez Google.
 *  - Sans réponse en attente, une demande de l'assistant reçoit une réponse de test signalée comme simulée
 *    (contrôles de l'interface dans le navigateur) : ce n'est jamais une réponse d'IA.
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit('Accès refusé');
}

$dir = (string) getenv('WI_MOCK_DIR');
$keys = array_values(array_filter(array_map('trim', explode(',', (string) getenv('WI_MOCK_KEYS')))));
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

/** Réponse JSON puis fin du script */
function reply(int $status, array $body, ?int $retryAfter = null): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    if ($retryAfter !== null) {
        header('Retry-After: ' . $retryAfter);
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Réponse 200 avec un candidat (texte et raison de fin) */
function candidate(string $text, string $finish, string $model): never
{
    reply(200, [
        'candidates'    => [['content' => ['role' => 'model', 'parts' => [['text' => $text]]], 'finishReason' => $finish, 'index' => 0]],
        'usageMetadata' => ['promptTokenCount' => 30, 'candidatesTokenCount' => 12, 'totalTokenCount' => 42],
        'modelVersion'  => $model,
    ]);
}

/**
 * Réponse de test (assistant et dictée) : décrit ce que le serveur a reçu, sans rien inventer. Dictée : le serveur
 * simulé ne reconnaît aucune parole ; il indique seulement la durée du WAV reçu (silence complet : rien d'entendu).
 */
function defaultItem(array $body, string $model): array
{
    if (isset($body['generationConfig']['responseSchema']['properties']['transcription'])) {
        $wav = base64_decode((string) ($body['contents'][0]['parts'][1]['inlineData']['data'] ?? ''), true) ?: '';
        $rate = strlen($wav) >= 44 ? unpack('V', substr($wav, 28, 4))[1] : 0;
        $samples = substr($wav, 44);
        if ($rate <= 0 || trim($samples, "\0") === '') {
            return ['answer' => ['transcription' => '', 'langue' => 'none']];
        }
        $seconds = number_format(strlen($samples) / $rate, 1, ',', '');
        return ['answer' => ['transcription' => "Transcription simulée (serveur de test) : {$seconds} s d'audio WAV reçues.", 'langue' => 'fr']];
    }
    if (!isset($body['generationConfig']['responseSchema']['properties']['reponse'])) {
        return ['status' => 400, 'message' => 'Serveur simulé : aucune réponse préparée pour cette demande.'];
    }
    $turns = (array) ($body['contents'] ?? []);
    $last = (string) ($turns[count($turns) - 1]['parts'][0]['text'] ?? '');
    $system = (string) ($body['systemInstruction']['parts'][0]['text'] ?? '');
    // Titre de la section des faits, en début de ligne (les consignes citent aussi « the KNOWN FACTS below » plus haut)
    $facts = preg_match('/^KNOWN FACTS ABOUT THIS CONVERSATION[^\n]*\n(.*?)\n\nOUTPUT/ms', $system, $m) ? trim($m[1]) : '';
    $quote = str_replace(['|', "\n"], ['/', ' '], mb_substr($last, 0, 160));
    return ['answer' => [
        'urgence'     => (bool) preg_match('/douleur (thoracique|dans la poitrine)|chest pain|ألم في الصدر/iu', $last),
        'reponse'     => "### Réponse simulée\nCe texte vient du **serveur Gemini simulé** des tests automatiques : ce n'est pas une réponse d'IA.\n\n"
                       . "- Message reçu : « {$quote} »\n- Tours de conversation transmis : " . count($turns) . "\n"
                       . '- Faits connus transmis : ' . ($facts === '' || $facts === '(none yet)' ? 'aucun' : str_replace("\n", ' ; ', $facts)) . "\n\n"
                       . "| Élément | Valeur |\n|---|---|\n| Modèle | {$model} |\n| Tours | " . count($turns) . " |",
        'titre'       => 'Conversation de test',
        'memoire'     => ['Dernier message de test : ' . mb_substr(str_replace("\n", ' ', $last), 0, 80)],
        'suggestions' => ['Et ensuite ?'],
    ]];
}

if ($path === '/__idle') {
    // Le serveur intégré traite une demande à la fois : cette réponse arrive quand les précédentes sont finies
    header('Content-Type: text/plain');
    exit('idle');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !preg_match('#^/v1beta/models/([A-Za-z0-9.\-]+):generateContent$#', $path, $m)) {
    reply(404, ['error' => ['code' => 404, 'message' => 'Not found', 'status' => 'NOT_FOUND']]);
}
$model = $m[1];
$key = (string) ($_SERVER['HTTP_X_GOOG_API_KEY'] ?? '');
$body = json_decode((string) file_get_contents('php://input'), true);
$body = is_array($body) ? $body : [];
file_put_contents($dir . '/requests.jsonl', json_encode([
    'model'        => $model,
    'key'          => array_search($key, $keys, true),   // numéro de la clé (false : clé inconnue), jamais sa valeur
    'key_in_url'   => isset($_GET['key']),
    'content_type' => (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
    'body'         => $body,
], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

if ($key === '' || !in_array($key, $keys, true)) {
    reply(400, ['error' => ['code' => 400, 'message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT',
        'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'API_KEY_INVALID', 'domain' => 'googleapis.com']]]]);
}

$queueFile = $dir . '/queue.json';
$queue = is_file($queueFile) ? json_decode((string) file_get_contents($queueFile), true) : [];
$item = is_array($queue) && $queue ? array_shift($queue) : null;
file_put_contents($queueFile, json_encode(is_array($queue) ? $queue : [], JSON_UNESCAPED_UNICODE), LOCK_EX);
$item ??= defaultItem($body, $model);

if (!empty($item['delay'])) {
    sleep((int) $item['delay']);
}
if (isset($item['answer'])) {
    candidate(json_encode($item['answer'], JSON_UNESCAPED_UNICODE), 'STOP', $model);
}
if (isset($item['text'])) {
    candidate((string) $item['text'], (string) ($item['finish'] ?? 'STOP'), $model);
}
if (isset($item['finish'])) {
    candidate('', (string) $item['finish'], $model);
}
if (isset($item['blocked'])) {
    reply(200, ['promptFeedback' => ['blockReason' => (string) $item['blocked']], 'modelVersion' => $model]);
}
$status = (int) ($item['status'] ?? 500);
$names = [400 => 'INVALID_ARGUMENT', 403 => 'PERMISSION_DENIED', 404 => 'NOT_FOUND', 429 => 'RESOURCE_EXHAUSTED', 500 => 'INTERNAL', 503 => 'UNAVAILABLE'];
reply($status, ['error' => ['code' => $status, 'message' => (string) ($item['message'] ?? 'Simulated error'),
    'status' => $names[$status] ?? 'UNKNOWN', 'details' => (array) ($item['details'] ?? [])]], isset($item['retry_after']) ? (int) $item['retry_after'] : null);
