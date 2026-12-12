<?php
/**
 * tests/etsi/lib.php - outils communs aux tests du module « Et si… ».
 *
 * Les tests se lancent en ligne de commande seulement : ce fichier refuse tout appel par le serveur web,
 * et le dossier est aussi fermé à Apache par son .htaccess.
 * Les tests qui écrivent dans la base créent des comptes de test (…@example.test) et les suppriment à la fin.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé');
}

define('WI_TESTS_ROOT', dirname(__DIR__, 2));   // racine du projet LabTrack
define('WI_TESTS_MODULE', WI_TESTS_ROOT);       // les fichiers du module sont dans les dossiers communs
require_once WI_TESTS_ROOT . '/config/etsi_autoload.php';  // constantes et chargement des classes du module, comme sur le site

$wiPass = 0;
$wiFail = 0;

/** Affiche le résultat d'une vérification ; le détail n'est montré qu'en cas d'échec */
function check(string $label, bool $ok, string $detail = ''): void
{
    global $wiPass, $wiFail;
    $ok ? $wiPass++ : $wiFail++;
    echo ($ok ? '[OK]   ' : '[FAIL] ') . $label . ($detail !== '' && !$ok ? ' -> ' . mb_substr($detail, 0, 600) : '') . "\n";
}

/** Dernière ligne de chaque test, puis code de sortie : 0 si tout est bon, 1 sinon */
function finish(): void
{
    global $wiPass, $wiFail;
    echo "\nRésultat : $wiPass OK, $wiFail échec(s)\n";
    exit($wiFail === 0 ? 0 : 1);
}

/**
 * URL de index.php donnée en argument, pour les tests HTTP. Seule une adresse locale est acceptée :
 * les comptes de test sont créés dans la base locale du projet.
 */
function localUrl(?string $url): string
{
    $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
    $local = in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
    if (!$local || !preg_match('#^https?://#i', (string) $url)) {
        fwrite(STDERR, "Donner l'adresse locale de index.php, par exemple : http://localhost/<dossier du projet>/index.php\n");
        exit(2);
    }
    return $url;
}

/** Requête HTTP avec un fichier de cookies (une session par fichier) ; renvoie [code, corps, en-têtes] */
function httpRequest(string $jar, string $url, ?array $form = null, ?array $json = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar,
                            CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60]);
    if ($form !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    } elseif ($json !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
        $headers[] = 'Content-Type: application/json';
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [$code, substr($raw, $size), substr($raw, 0, $size)];
}

/** Arrête le test si le site ne répond pas (avant de créer quoi que ce soit dans la base) */
function requireServer(string $base): void
{
    $jar = (string) tempnam(sys_get_temp_dir(), 'wi');
    [$code] = httpRequest($jar, $base . '?page=login');
    @unlink($jar);
    if ($code !== 200) {
        fwrite(STDERR, "Le site ne répond pas à $base (code $code) : Apache et MySQL sont-ils démarrés ?\n");
        exit(2);
    }
}

// ==============================================================
// Comptes de test (base locale du projet)
// ==============================================================

/**
 * Connexion à la base du projet (config/database.php), tables du module à jour comme sur le site : les migrations
 * en attente sont appliquées. $migrate = false : connexion seule (test des migrations, qui travaille à part).
 */
function testDb(bool $migrate = true): PDO
{
    require_once WI_TESTS_ROOT . '/config/database.php';
    $db = Database::getConnexion();
    if ($migrate) {
        WhatIfMigrator::ensureUpToDate($db);
    }
    return $db;
}

/**
 * Compte de test (…@example.test, code unique, mot de passe aléatoire), supprimé par deleteTestUsers().
 * @return array{id: int, email: string, password: string}
 */
function createTestUser(PDO $db, string $role = 'patient', string $lang = 'fr'): array
{
    $email = 'wi-test-' . bin2hex(random_bytes(4)) . '@example.test';
    $password = bin2hex(random_bytes(12));
    do {
        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $stmt = $db->prepare('SELECT COUNT(*) FROM utilisateur WHERE code = :c');
        $stmt->execute(['c' => $code]);
    } while ((int) $stmt->fetchColumn() > 0);
    $db->prepare("INSERT INTO utilisateur (nom, email, code, password, role, langue) VALUES ('Test What-If', :e, :c, :p, :r, :l)")
        ->execute(['e' => $email, 'c' => $code, 'p' => password_hash($password, PASSWORD_DEFAULT), 'r' => $role, 'l' => $lang]);
    return ['id' => (int) $db->lastInsertId(), 'email' => $email, 'password' => $password];
}

/** Supprime les comptes de test (leurs conversations, programmes et appels suivent : ON DELETE CASCADE) */
function deleteTestUsers(PDO $db, array $ids): void
{
    foreach ($ids as $id) {
        $db->prepare("DELETE FROM utilisateur WHERE id = :id AND email LIKE '%@example.test'")->execute(['id' => (int) $id]);
    }
}

/**
 * Connexion d'un compte dans une session HTTP (fichier de cookies) ; renvoie le code HTTP (302 si réussie).
 * Captcha Cloudflare Turnstile : le jeton factice de Cloudflare est envoyé. Il est accepté avec les clés
 * de TEST (config/captcha.example.php) et ignoré quand le captcha est désactivé ; avec de vraies clés de
 * production, Cloudflare le refuse : lancer alors les tests HTTP avec les clés de test.
 */
function httpLogin(string $jar, string $base, string $email, string $password): int
{
    [, $html] = httpRequest($jar, $base . '?page=login');
    [$code] = httpRequest($jar, $base . '?page=login', ['csrf_token' => csrfFrom($html), 'email' => $email, 'password' => $password,
        'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX']);
    return $code;
}

/** Jeton CSRF d'une page (champ caché csrf_token ou attribut data-csrf) */
function csrfFrom(string $html): string
{
    return preg_match('/name="csrf_token" value="([^"]+)"|data-csrf="([^"]+)"/', $html, $m) ? ($m[1] !== '' ? $m[1] : $m[2]) : '';
}

// ==============================================================
// Serveur Gemini simulé (tests/mock_gemini.php)
// ==============================================================

/**
 * Lance le serveur simulé sur un port libre de 127.0.0.1 ; il est arrêté à la fin du test.
 * @param string[] $keys clés acceptées (les autres reçoivent API_KEY_INVALID)
 * @return array{url: string, dir: string, process: resource}
 */
function startMockGemini(array $keys): array
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wi_mock_' . bin2hex(random_bytes(4));
    mkdir($dir);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$socket) {
        fwrite(STDERR, "Aucun port libre pour le serveur simulé : $errstr\n");
        exit(2);
    }
    $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);
    $log = $dir . DIRECTORY_SEPARATOR . 'server.log';
    $env = array_merge(getenv(), ['WI_MOCK_DIR' => $dir, 'WI_MOCK_KEYS' => implode(',', $keys)]);
    $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . DIRECTORY_SEPARATOR . 'mock_gemini.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $dir, $env);
    if (!is_resource($process)) {
        fwrite(STDERR, "Le serveur simulé n'a pas démarré\n");
        exit(2);
    }
    $mock = ['url' => "http://127.0.0.1:$port", 'dir' => $dir, 'process' => $process];
    register_shutdown_function('stopMockGemini', $mock);
    for ($i = 0; $i < 50; $i++) {
        if (@file_get_contents($mock['url'] . '/__idle') === 'idle') {
            return $mock;
        }
        usleep(100_000);
    }
    fwrite(STDERR, "Le serveur simulé ne répond pas sur {$mock['url']}\n");
    exit(2);
}

/** Attend que le serveur simulé ait fini les demandes en cours (il les traite une par une) */
function mockIdle(array $mock): void
{
    @file_get_contents($mock['url'] . '/__idle', false, stream_context_create(['http' => ['timeout' => 60]]));
}

/** Vide la file d'attente et le journal des demandes, puis prépare les réponses suivantes */
function mockQueue(array $mock, array $items = []): void
{
    mockIdle($mock);
    file_put_contents($mock['dir'] . '/queue.json', json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
    file_put_contents($mock['dir'] . '/requests.jsonl', '');
}

/** Demandes reçues depuis le dernier mockQueue() : [['model', 'key', 'key_in_url', 'content_type', 'body'], ...] */
function mockRequests(array $mock): array
{
    mockIdle($mock);
    $file = $mock['dir'] . '/requests.jsonl';
    $lines = is_file($file) ? array_filter(explode("\n", (string) file_get_contents($file))) : [];
    return array_map(fn(string $l) => json_decode($l, true), array_values($lines));
}

function stopMockGemini(array $mock): void
{
    if (is_resource($mock['process'])) {
        proc_terminate($mock['process']);
        proc_close($mock['process']);
    }
    foreach (glob($mock['dir'] . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($mock['dir']);
}

/** Erreur 429 de Google : limite par minute (RetryInfo) ou quota du jour épuisé (QuotaFailure PerDay) */
function mock429(bool $perDay, string $retryDelay = '1s'): array
{
    $details = [['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => $retryDelay]];
    if ($perDay) {
        $details[] = ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure',
                      'violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]];
    }
    return ['status' => 429, 'message' => 'You exceeded your current quota.', 'details' => $details];
}

/** Journaux d'erreurs d'Apache et de PHP (XAMPP) : taille au début du test, pour ne lire ensuite que les nouvelles lignes */
function logSizes(): array
{
    $sizes = [];
    foreach (['C:/xampp/apache/logs/error.log', 'C:/xampp/php/logs/php_error_log', (string) ini_get('error_log')] as $log) {
        $path = $log !== '' ? realpath($log) : false;
        if ($path !== false && is_file($path)) {
            clearstatcache(true, $path);
            $sizes[$path] = (int) filesize($path);
        }
    }
    return $sizes;
}

/**
 * Nouvelles lignes des journaux, écrites depuis logSizes(), qui signalent une erreur PHP ou citent le projet.
 * Les refus d'accès d'Apache (AH01630) ne comptent pas : les tests vérifient justement que les fichiers protégés sont refusés.
 */
function newLogErrors(array $sizes): array
{
    $project = preg_quote(basename(WI_TESTS_ROOT), '/');
    $found = [];
    foreach ($sizes as $path => $size) {
        clearstatcache(true, $path);
        if ((int) filesize($path) <= $size) {
            continue;
        }
        $fh = fopen($path, 'r');
        fseek($fh, $size);
        foreach (explode("\n", trim((string) stream_get_contents($fh))) as $line) {
            if (preg_match('/' . $project . '|What-If|PHP (Fatal|Warning|Notice|Deprecated|Parse)/i', $line) && !str_contains($line, 'AH01630')) {
                $found[] = basename($path) . ': ' . mb_substr($line, 0, 300);
            }
        }
        fclose($fh);
    }
    return $found;
}
