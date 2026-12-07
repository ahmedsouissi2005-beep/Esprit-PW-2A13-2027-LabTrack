<?php
/**
 * What-If/tests/assistant_http_test.php - page et API JSON de l'assistant (index.php?page=etsi et etsi_api),
 * par HTTP à travers Apache, comme le navigateur.
 *
 * Toujours : fichiers du module jamais servis par Apache (.env, PHP, SQL, documentation, tests), accès refusé sans
 * connexion, jeton CSRF obligatoire, GET refusé, aucune clé dans la page, JavaScript sans innerHTML ; écran de choix de
 * la langue (3 boutons, conversation cachée), changement de langue qui garde la conversation, dictée refusée avant tout
 * appel à Gemini (vide, mal encodée, autre format, plus de 60 s) avec un message dans la langue de l'utilisateur.
 * Avec le serveur Gemini simulé, si What-If/.env n'existe pas (un fichier .env temporaire le désigne, supprimé à la
 * fin) : état, accord, envoi et réponse, textes renvoyés bruts, mémoire transmise au message suivant, ouverture,
 * séparation entre comptes, erreurs traduites (quota, limite par minute, demande bloquée, clé refusée), suppression.
 * Comptes de test (…@example.test) créés puis supprimés ; journaux d'Apache et de PHP relus à la fin.
 *
 * Lancer : php What-If/tests/assistant_http_test.php http://localhost/<dossier du projet>/index.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$base = localUrl($argv[1] ?? null);
requireServer($base);
$db = testDb();
require_once WI_TESTS_MODULE . '/backend/services/GeminiConfig.php';
$logs = logSizes();
$root = substr($base, 0, (int) strrpos($base, '/'));   // dossier du projet sur le serveur
$fr = (require WI_TESTS_ROOT . '/config/lang/fr.php') + (require WI_TESTS_MODULE . '/config/lang/fr.php');
$en = (require WI_TESTS_ROOT . '/config/lang/en.php') + (require WI_TESTS_MODULE . '/config/lang/en.php');
$ar = (require WI_TESTS_ROOT . '/config/lang/ar.php') + (require WI_TESTS_MODULE . '/config/lang/ar.php');
$envFile = WI_TESTS_MODULE . '/.env';
$envCreated = false;
$jars = [];
$jar = function () use (&$jars): string {
    return $jars[] = (string) tempnam(sys_get_temp_dir(), 'wi');
};
$api = function (string $jar, array $payload, ?string $token) use ($base): array {
    [$code, $body, $headers] = httpRequest($jar, $base . '?page=etsi_api', null, $payload, $token === null ? [] : ['X-CSRF-Token: ' . $token]);
    return [$code, json_decode($body, true) ?: [], $headers, $body];
};
$noPhpError = fn(string $html): bool => !preg_match('/(Warning|Fatal error|Notice|Deprecated|Uncaught)\b/', $html);

$a = createTestUser($db);
$b = createTestUser($db, 'patient', 'en');
try {
    // ================= Fichiers protégés =================
    echo "--- Fichiers du module jamais servis par Apache ---\n";
    $anon = $jar();
    foreach (['What-If/.env.example', 'What-If/.htaccess', 'What-If/README.md', 'What-If/database/schema.sql', 'What-If/tests/lib.php',
              'What-If/tests/mock_gemini.php', 'What-If/backend/services/GeminiConfig.php', 'What-If/config/lang/fr.php'] as $path) {
        [$c] = httpRequest($anon, "$root/$path");
        check("$path : refusé", in_array($c, [403, 404], true), "code $c");
    }
    [$c, $js] = httpRequest($anon, "$root/What-If/assets/js/etsi-assistant.js");
    check('JavaScript de la page servi', $c === 200 && str_contains($js, 'X-CSRF-Token'), "code $c");
    check('JavaScript : aucun texte reçu inséré comme du HTML (ni innerHTML, ni insertAdjacentHTML, ni document.write)',
        !preg_match('/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write/', $js));

    // ================= Sans connexion =================
    echo "\n--- Sans connexion ---\n";
    [$c, , $h] = httpRequest($anon, "$base?page=etsi");
    check('page de l\'assistant : redirection vers la connexion', $c === 302 && (bool) preg_match('/^Location: index\.php\?page=login\s*$/mi', $h), "code $c");
    [$c, $r] = $api($anon, ['action' => 'state'], null);
    check('API : 401 « login »', $c === 401 && ($r['code'] ?? '') === 'login', "code $c");

    // ================= Compte A connecté =================
    echo "\n--- Compte connecté : page et protections de l'API ---\n";
    $jarA = $jar();
    check('connexion du compte de test A', httpLogin($jarA, $base, $a['email'], $a['password']) === 302);
    [$c, $page] = httpRequest($jarA, "$base?page=etsi");
    $csrf = csrfFrom($page);
    check('page affichée avec son jeton CSRF', $c === 200 && str_contains($page, 'id="lt-ai"') && $csrf !== '', "code $c");
    check('page : aucune erreur PHP', $noPhpError($page));
    // Clés réellement configurées (What-If/.env, config/ai.local.php) : comparées à la page, jamais affichées
    $configuredKeys = GeminiConfig::load()->keys();
    check('page : ni clé API ni adresse de Gemini', !str_contains($page, 'generativelanguage') && !preg_match('/AIza[0-9A-Za-z_\-]{20,}/', $page)
        && !array_filter($configuredKeys, fn(string $key) => str_contains($page, $key)));
    [$c, $r] = $api($jarA, ['action' => 'state'], null);
    check('API sans jeton CSRF : 403 « csrf »', $c === 403 && ($r['code'] ?? '') === 'csrf', "code $c");
    [$c] = $api($jarA, ['action' => 'state'], 'jeton-faux');
    check('API avec un faux jeton : 403', $c === 403, "code $c");
    [$c] = httpRequest($jarA, "$base?page=etsi_api", null, null, ['X-CSRF-Token: ' . $csrf]);
    check('API en GET : 403', $c === 403, "code $c");
    [$c, $r, $h] = $api($jarA, ['action' => 'state'], $csrf);
    check('état : 200 en JSON, jamais mis en cache', $c === 200 && ($r['ok'] ?? false) === true
        && stripos($h, 'Content-Type: application/json') !== false && stripos($h, 'Cache-Control: no-store') !== false, "code $c");
    check('état : historique vide, accord pas encore donné', ($r['conversations'] ?? null) === [] && ($r['consent'] ?? null) === false);
    [$c, $r] = $api($jarA, ['action' => 'inconnue'], $csrf);
    check('action inconnue : 400', $c === 400 && ($r['code'] ?? '') === 'action', "code $c");

    // ================= Choix de la langue et dictée (aucun appel à Gemini) =================
    echo "\n--- Écran de langue, menu de langue et dictée (refus avant tout appel à Gemini) ---\n";
    $greeting = fn(array $texts): string => htmlspecialchars(explode("\n", $texts['etsi_ai_greeting'])[0], ENT_QUOTES);
    check('écran de bienvenue présent, conversation cachée jusqu\'au choix de la langue',
        str_contains($page, 'data-ai-gate') && str_contains($page, 'class="lt-ai is-gated" id="lt-ai"') && str_contains($page, $fr['etsi_ai_gate_title']));
    check('trois boutons de langue (Français, English, العربية) envoyés à set_lang avec le jeton CSRF',
        preg_match_all('/name="langue" value="(?:fr|en|ar)" class="lt-ai-gate-btn/', $page) === 3
        && str_contains($page, 'Français') && str_contains($page, 'English') && str_contains($page, 'العربية')
        && substr_count($page, 'action="index.php?page=set_lang"') >= 3 && substr_count($page, 'value="' . $csrf . '"') >= 3);
    check('message de bienvenue en français, menu de langue, bouton micro et scripts de la page',
        str_contains($page, $greeting($fr)) && str_contains($page, 'data-ai-langmenu') && str_contains($page, 'data-ai-mic')
        && str_contains($page, 'etsi-lang-gate.js') && str_contains($page, 'etsi-voice.js') && str_contains($page, 'data-voice-max="60"'));
    check('envoi de la voix à Google Gemini annoncé : dans l\'accord et sous le micro pendant l\'enregistrement',
        str_contains($page, $fr['etsi_ai_consent_4']) && str_contains($page, $fr['etsi_ai_voice_note']));
    foreach (['etsi-lang-gate.js', 'etsi-voice.js'] as $script) {
        [$c, $js] = httpRequest($anon, "$root/What-If/assets/js/$script");
        check("$script servi, sans HTML inséré ni adresse de Gemini", $c === 200 && !str_contains($js, 'generativelanguage')
            && !preg_match('/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write/', $js), "code $c");
    }
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => ''], null);
    check('dictée sans jeton CSRF : 403', $c === 403 && ($r['code'] ?? '') === 'csrf', "code $c");
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => ''], $csrf);
    check('dictée vide : 422 « audio_empty », message expliqué en français',
        $c === 422 && ($r['code'] ?? '') === 'audio_empty' && ($r['error'] ?? '') === $fr['etsi_ai_err_audio_empty'], "code $c");
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => '%%% pas du base64 %%%'], $csrf);
    check('dictée mal encodée : 422 « audio_format »', $c === 422 && ($r['code'] ?? '') === 'audio_format', "code $c");
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => base64_encode('ID3' . str_repeat('x', 200))], $csrf);
    check('fichier qui n\'est pas un WAV : 422 « audio_format »', $c === 422 && ($r['code'] ?? '') === 'audio_format', "code $c");
    $samples = str_repeat("\0", 62 * 32000);   // 62 s de silence, mono 16 kHz 16 bits
    $long = 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16) . 'data' . pack('V', strlen($samples)) . $samples;
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => base64_encode($long)], $csrf);
    check('dictée de plus de 60 s (2,6 Mo envoyés) : lue en entier, refusée « audio_too_long » (413)',
        $c === 413 && ($r['code'] ?? '') === 'audio_too_long' && ($r['error'] ?? '') === $fr['etsi_ai_err_audio_too_long'], "code $c");
    // Langue choisie sur l'écran ou dans le menu : retour sur l'assistant, conversation ouverte gardée
    [$c, , $h] = httpRequest($jarA, "$base?page=set_lang", ['csrf_token' => $csrf, 'back' => 'etsi', 'back_query' => 'id=123', 'langue' => 'ar']);
    check('choix de l\'arabe : retour sur l\'assistant avec la conversation ouverte (?id=)',
        $c === 302 && (bool) preg_match('/^Location: index\.php\?page=etsi&id=123\s*$/mi', $h), "code $c");
    [$c, $pageAr] = httpRequest($jarA, "$base?page=etsi&id=123");
    check('page en arabe, de droite à gauche : écran, message de bienvenue et menu en arabe',
        $c === 200 && str_contains($pageAr, 'dir="rtl"') && str_contains($pageAr, $ar['etsi_ai_gate_title']) && str_contains($pageAr, $greeting($ar))
        && str_contains($pageAr, 'data-lang="ar"') && str_contains($pageAr, 'name="back_query" value="id=123"'), "code $c");
    [$c, $r] = $api($jarA, ['action' => 'transcribe', 'audio' => ''], $csrf);
    check('erreur de dictée expliquée en arabe', ($r['error'] ?? '') === $ar['etsi_ai_err_audio_empty'], "code $c");
    httpRequest($jarA, "$base?page=set_lang", ['csrf_token' => $csrf, 'back' => 'etsi', 'back_query' => '', 'langue' => 'fr']);
    [, $pageFr] = httpRequest($jarA, "$base?page=etsi");
    check('retour au français : page de gauche à droite', str_contains($pageFr, 'dir="ltr"') && str_contains($pageFr, $greeting($fr)));
    $jarE = $jar();
    httpLogin($jarE, $base, $b['email'], $b['password']);
    [$c, $pageEn] = httpRequest($jarE, "$base?page=etsi");
    check('compte en anglais : écran et message de bienvenue en anglais',
        $c === 200 && str_contains($pageEn, $en['etsi_ai_gate_title']) && str_contains($pageEn, $greeting($en)), "code $c");
    $configured = (bool) ($api($jarA, ['action' => 'state'], $csrf)[1]['configured'] ?? false);
    if (!$configured) {
        [$c, $r] = $api($jarA, ['action' => 'send', 'message' => 'Bonjour'], $csrf);
        check('sans clé Gemini : 503 « not_configured », message expliqué', $c === 503 && ($r['code'] ?? '') === 'not_configured'
            && ($r['error'] ?? '') === $fr['etsi_ai_err_not_configured'], "code $c");
    } else {
        echo "(une clé Gemini est déjà configurée : le cas « sans clé » n'est pas testé)\n";
    }

    // ================= Avec le serveur Gemini simulé =================
    if (is_file($envFile)) {
        echo "\n(What-If/.env existe déjà : les tests avec le serveur Gemini simulé sont sautés pour ne pas toucher à vos réglages)\n";
    } else {
        echo "\n--- Conversation avec le serveur Gemini simulé ---\n";
        $mock = startMockGemini(['cle-test-http']);
        file_put_contents($envFile, "# Fichier temporaire des tests automatiques (What-If/tests/assistant_http_test.php), supprimé à la fin\n"
            . "GEMINI_API_KEY=cle-test-http\nGEMINI_BASE_URL={$mock['url']}\nGEMINI_MODEL=modele-a\nGEMINI_FALLBACK_MODELS=modele-b\n"
            . "GEMINI_TIMEOUT=20\nWHATIF_MAX_PER_MINUTE=30\n");
        $envCreated = true;
        [$c] = httpRequest($anon, "$root/What-If/.env");
        check('What-If/.env : refusé par Apache', in_array($c, [403, 404], true), "code $c");
        [$c, $r] = $api($jarA, ['action' => 'state'], $csrf);
        check('état : assistant configuré', $c === 200 && ($r['configured'] ?? false) === true, "code $c");
        mockQueue($mock);
        [$c, $r] = $api($jarA, ['action' => 'send', 'message' => 'Bonjour'], $csrf);
        check('envoi sans accord : 409 « consent »', $c === 409 && ($r['code'] ?? '') === 'consent' && ($r['error'] ?? '') === $fr['etsi_ai_err_consent'], "code $c");
        [$c, $r] = $api($jarA, ['action' => 'consent'], $csrf);
        check('accord donné', $c === 200 && ($r['consent'] ?? null) === true, "code $c");
        [$c, $r] = $api($jarA, ['action' => 'send', 'message' => "  \n "], $csrf);
        check('message vide : 422 « empty »', $c === 422 && ($r['code'] ?? '') === 'empty', "code $c");
        [$c, $r] = $api($jarA, ['action' => 'send', 'message' => str_repeat('a', 2001)], $csrf);
        check('message trop long : 422 « too_long »', $c === 422 && ($r['code'] ?? '') === 'too_long', "code $c");
        check('rien n\'est parti vers Gemini', mockRequests($mock) === []);

        $question = '<img src=x onerror=alert(1)> Et si je prends de l\'ibuprofène avec mon traitement pour la tension ?';
        mockQueue($mock, [['answer' => [
            'urgence' => false, 'reponse' => "### Réponse\n<script>alert('x')</script> **Texte** de test.",
            'titre' => '<b>Ibuprofène</b> et tension', 'memoire' => ['Traitement pour la tension'], 'suggestions' => ['Et si <i>j\'arrête</i> ?'],
        ]]]);
        [$c, $r, , $raw] = $api($jarA, ['action' => 'send', 'message' => $question], $csrf);
        $convId = (int) ($r['conversation']['id'] ?? 0);
        check('envoi : 200, question et réponse renvoyées', $c === 200 && count($r['messages'] ?? []) === 2 && $convId > 0, "code $c " . mb_substr($raw, 0, 200));
        check('question et réponse renvoyées en texte brut (la page les affiche comme du texte)',
            ($r['messages'][0]['text'] ?? '') === $question && str_contains($r['messages'][1]['text'] ?? '', "<script>alert('x')</script>"));
        check('titre et suggestions sans balise', ($r['conversation']['titre'] ?? '') === 'Ibuprofène et tension'
            && ($r['messages'][1]['suggestions'] ?? null) === ["Et si j'arrête ?"]);
        check('historique renvoyé avec la nouvelle conversation', array_column($r['conversations'] ?? [], 'id') === [$convId]);
        check('rien d\'autre envoyé au navigateur (ni mémoire, ni modèle, ni clé)',
            !str_contains($raw, 'Traitement pour la tension') && !str_contains($raw, 'modele') && !str_contains($raw, 'cle-test-http')
            && array_keys($r['messages'][1] ?? []) === ['id', 'role', 'text', 'urgence', 'suggestions', 'created_at']);

        mockQueue($mock);   // réponse par défaut du serveur simulé : elle décrit ce qu'il a reçu
        [$c, $r] = $api($jarA, ['action' => 'send', 'id' => $convId, 'message' => "et si j'en prends deux par jour ?"], $csrf);
        $reply = (string) ($r['messages'][1]['text'] ?? '');
        check('question suivante : historique (3 tours) et faits retenus transmis à Gemini',
            $c === 200 && str_contains($reply, 'Tours de conversation transmis : 3') && str_contains($reply, 'Traitement pour la tension'), "code $c");
        [$c, $r] = $api($jarA, ['action' => 'open', 'id' => $convId], $csrf);
        check('ouverture : les 4 messages dans l\'ordre', $c === 200
            && array_column($r['conversation']['messages'] ?? [], 'role') === ['user', 'assistant', 'user', 'assistant'], "code $c");
        [$c, $r] = $api($jarA, ['action' => 'state', 'id' => $convId], $csrf);
        check('état avec un identifiant : conversation ouverte au chargement', $c === 200 && ($r['conversation']['id'] ?? 0) === $convId);
        [$c, $page] = httpRequest($jarA, "$base?page=etsi&id=$convId");
        check('page avec ?id= : conversation à ouvrir indiquée au JavaScript', $c === 200 && str_contains($page, 'data-open="' . $convId . '"') && $noPhpError($page));

        // ----- Séparation entre comptes -----
        echo "\n--- Séparation entre deux comptes ---\n";
        $jarB = $jar();
        check('connexion du compte de test B (interface en anglais)', httpLogin($jarB, $base, $b['email'], $b['password']) === 302);
        $csrfB = csrfFrom(httpRequest($jarB, "$base?page=etsi")[1]);
        [$c, $r] = $api($jarB, ['action' => 'open', 'id' => $convId], $csrfB);
        check('compte B : conversation de A introuvable (404), message en anglais',
            $c === 404 && ($r['code'] ?? '') === 'not_found' && ($r['error'] ?? '') === $en['etsi_ai_err_not_found'], "code $c");
        [$c] = $api($jarB, ['action' => 'delete', 'id' => $convId], $csrfB);
        check('compte B : suppression refusée (404)', $c === 404, "code $c");
        $api($jarB, ['action' => 'consent'], $csrfB);
        mockQueue($mock);
        [$c] = $api($jarB, ['action' => 'send', 'id' => $convId, 'message' => 'I continue this conversation'], $csrfB);
        check('compte B : envoi dans la conversation de A refusé (404), rien envoyé à Gemini', $c === 404 && mockRequests($mock) === [], "code $c");
        [$c, $r] = $api($jarB, ['action' => 'state', 'id' => $convId], $csrfB);
        check('compte B : état sans la conversation de A', $c === 200 && ($r['conversations'] ?? null) === [] && array_key_exists('conversation', $r) && $r['conversation'] === null);
        [$c] = $api($jarB, ['action' => 'state'], $csrf);
        check('jeton CSRF d\'une autre session refusé', $c === 403, "code $c");

        // ----- Erreurs de Gemini -----
        echo "\n--- Erreurs de Gemini expliquées à l'utilisateur ---\n";
        $keyError = ['status' => 400, 'message' => 'API key not valid. Please pass a valid API key.',
                     'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => 'API_KEY_INVALID']]];
        // [cas, réponses du serveur simulé, code HTTP, code d'erreur, nouvel essai proposé, délai attendu (null : non vérifié)]
        $cases = [
            ['quota du jour épuisé (les deux modèles)', [mock429(true), mock429(true)], 429, 'quota', false, null],
            ['trop de demandes par minute chez Google', [mock429(false, '30s'), mock429(false, '30s')], 429, 'rate_limited', true, 30],
            ['message bloqué par les filtres', [['blocked' => 'SAFETY']], 422, 'blocked', false, null],
            ['clé refusée par Google', [$keyError], 503, 'invalid_key', false, null],
        ];
        foreach ($cases as [$label, $queue, $status, $codeName, $retryable, $wait]) {
            mockQueue($mock, $queue);
            [$c, $r, , $raw] = $api($jarA, ['action' => 'send', 'id' => $convId, 'message' => 'Question de test'], $csrf);
            $message = $fr['etsi_ai_err_' . $codeName];
            $expected = $wait !== null ? sprintf($message, $wait . ' s') : $message;
            check("$label : $status « $codeName », message expliqué" . ($retryable ? ', nouvel essai proposé' : '') . ($wait !== null ? " dans $wait s" : ''),
                $c === $status && ($r['code'] ?? '') === $codeName && ($r['error'] ?? '') === $expected && ($r['retryable'] ?? null) === $retryable
                && ($wait === null || ($r['retry_after'] ?? null) === $wait) && !str_contains($raw, 'cle-test-http'), "code $c " . mb_substr($raw, 0, 300));
        }
        [$c, $r] = $api($jarA, ['action' => 'open', 'id' => $convId], $csrf);
        check('après ces erreurs : aucun message ajouté', count($r['conversation']['messages'] ?? []) === 4);

        // ----- Suppression -----
        echo "\n--- Suppression et retrait de l'accord ---\n";
        [$c, $r] = $api($jarA, ['action' => 'delete', 'id' => $convId], $csrf);
        check('suppression : 200, historique vide', $c === 200 && ($r['conversations'] ?? null) === [], "code $c");
        [$c] = $api($jarA, ['action' => 'open', 'id' => $convId], $csrf);
        check('conversation supprimée : 404', $c === 404, "code $c");
        [$c, $r] = $api($jarA, ['action' => 'withdraw'], $csrf);
        check('accord retiré', $c === 200 && ($r['consent'] ?? null) === false, "code $c");
    }
} finally {
    if ($envCreated) {
        @unlink($envFile);
    }
    deleteTestUsers($db, [$a['id'], $b['id']]);
    foreach ($jars as $file) {
        @unlink($file);
    }
}

echo "\n--- Nettoyage et journaux ---\n";
check('fichier .env temporaire supprimé', !$envCreated || !is_file($envFile));
$stmt = $db->prepare('SELECT COUNT(*) FROM utilisateur WHERE id IN (:a, :b)');
$stmt->execute(['a' => $a['id'], 'b' => $b['id']]);
check('comptes de test supprimés', (int) $stmt->fetchColumn() === 0);
$errors = newLogErrors($logs);
check('journaux d\'Apache et de PHP : aucune nouvelle erreur', !$errors, implode("\n", $errors));
finish();
