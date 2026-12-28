<?php
/**
 * tests/etsi/assistant_service_test.php - conversations de l'assistant (ConversationService) avec la base
 * locale du projet et le serveur Gemini simulé.
 *
 * Vérifie : accord obligatoire avant tout envoi, message vide ou trop long, première réponse (titre, mémoire,
 * journal des appels), historique et faits retenus renvoyés à Gemini au message suivant, aucune donnée d'identité
 * dans la demande, séparation entre deux comptes, erreurs de Gemini (rien n'est enregistré), limites par minute
 * et par jour, urgence, nettoyage de la réponse, langue de réponse demandée à Gemini (celle choisie par l'utilisateur,
 * quelle que soit la langue du message), dictée vocale (WAV vérifié, transcription sans traduction, limites, journal),
 * titres remis sur leur ligne et dans la langue du texte, fenêtre des 20 derniers messages, titre stable après les
 * premiers échanges, suppression, retrait de l'accord, statistiques du backoffice.
 * Deux comptes de test (…@example.test) sont créés puis supprimés avec toutes leurs données.
 *
 * Lancer : php tests/etsi/assistant_service_test.php   (MySQL démarré)
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';
$db = testDb();

$mock = startMockGemini(['cle-test-1']);

/** Service relié au serveur simulé (modèle principal « modele-a », secours « modele-b ») */
$service = function (array $values = []) use ($db, $mock): ConversationService {
    return new ConversationService($db, new GeminiClient(new GeminiConfig($values + [
        'GEMINI_BASE_URL' => $mock['url'], 'GEMINI_MODEL' => 'modele-a', 'GEMINI_FALLBACK_MODELS' => 'modele-b',
        'GEMINI_TIMEOUT' => '20', 'WHATIF_MAX_PER_MINUTE' => '60', 'WHATIF_MAX_PER_DAY' => '500',
    ], ['cle-test-1'])));
};
$chat = $service();

/** Réponse préparée pour le serveur simulé ; les champs absents prennent une valeur neutre */
$answer = fn(array $fields): array => ['answer' => $fields + [
    'urgence' => false, 'reponse' => 'Réponse de test', 'titre' => 'Titre de test', 'memoire' => [], 'suggestions' => [],
]];

/** Envoi : [résultat, null] ou [null, exception] */
$send = function (ConversationService $s, int $user, int $conversation, string $text, string $lang = 'fr'): array {
    try {
        return [$s->send($user, $conversation, $text, $lang), null];
    } catch (AssistantException|GeminiException $e) {
        return [null, $e];
    }
};
$code = fn(?Throwable $e): string => $e instanceof AssistantException || $e instanceof GeminiException ? $e->codeName : ($e ? get_class($e) : 'aucune erreur');
$count = function (string $sql, array $params) use ($db): int {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
};
$messageCount = fn(int $conversation): int => $count('SELECT COUNT(*) FROM etsi_ia_message WHERE conversation_id = :c', ['c' => $conversation]);
$lastCall = function (int $user) use ($db): array {
    $stmt = $db->prepare('SELECT statut, modele, jetons FROM etsi_ia_appel WHERE user_id = :u ORDER BY id DESC LIMIT 1');
    $stmt->execute(['u' => $user]);
    return $stmt->fetch() ?: [];
};
$system = fn(array $request): string => (string) ($request['body']['systemInstruction']['parts'][0]['text'] ?? '');
$turns = fn(array $request): array => array_map(
    fn(array $t): array => [(string) ($t['role'] ?? ''), (string) ($t['parts'][0]['text'] ?? '')],
    (array) ($request['body']['contents'] ?? [])
);

/**
 * Fichier WAV de test : $seconds de son (400 Hz) à $rate Hz sur $channels canaux ; $bits et $code (1 : PCM, 3 : nombres
 * flottants) permettent de fabriquer des formats refusés, $chunk un bloc supplémentaire avant les données.
 */
$wav = function (float $seconds, int $rate = 16000, int $channels = 1, int $bits = 16, int $code = 1, string $chunk = ''): string {
    $n = intdiv($rate, 400);
    $period = '';
    for ($i = 0; $i < $n; $i++) {
        $period .= str_repeat(pack('v', ((int) round(8000 * sin(2 * M_PI * $i / $n))) & 0xFFFF), $channels);
    }
    $frames = (int) round($seconds * $rate);
    $data = substr(str_repeat($period, intdiv($frames, $n) + 1), 0, $frames * $channels * 2);
    $block = $channels * intdiv($bits, 8);
    $body = 'WAVE' . 'fmt ' . pack('VvvVVvv', 16, $code, $channels, $rate, $rate * $block, $block, $bits) . $chunk
        . 'data' . pack('V', strlen($data)) . $data;
    return 'RIFF' . pack('V', strlen($body)) . $body;
};
/** Dictée : [résultat, null] ou [null, exception] */
$transcribe = function (ConversationService $s, int $user, string $audio): array {
    try {
        return [$s->transcribe($user, $audio), null];
    } catch (AssistantException|GeminiException $e) {
        return [null, $e];
    }
};

$a = createTestUser($db);
$b = createTestUser($db, 'patient', 'en');
$A = $a['id'];
$B = $b['id'];
$created = [];   // conversations créées pendant le test

try {
    // ================= Accord et validation =================
    echo "--- Accord et validation (avant tout appel à Gemini) ---\n";
    mockQueue($mock);
    check('nouveau compte : aucun accord enregistré', !$chat->hasConsent($A));
    [, $e] = $send($chat, $A, 0, "Et si j'arrête mon traitement ?");
    check('sans accord : refus « consent »', $code($e) === 'consent', $code($e));
    [, $e] = $send($chat, $A, 0, "  \n\t ");
    check('message vide : refus « empty »', $code($e) === 'empty', $code($e));
    [, $e] = $send($chat, $A, 0, "\u{200B}\u{FEFF}\x07\x00");
    check('message fait seulement de caractères invisibles : refus « empty »', $code($e) === 'empty', $code($e));
    [, $e] = $send($chat, $A, 0, str_repeat('é', ConversationService::MESSAGE_MAX + 1));
    check('message de plus de 2000 caractères : refus « too_long »', $code($e) === 'too_long', $code($e));
    [, $e] = $send(new ConversationService($db, new GeminiClient(new GeminiConfig(['GEMINI_BASE_URL' => $mock['url']], []))), $A, 0, 'Bonjour');
    check('sans clé Gemini : erreur « not_configured »', $code($e) === 'not_configured', $code($e));
    check('aucune de ces demandes n\'est partie vers Gemini', mockRequests($mock) === []);
    check('texte reçu nettoyé : fins de ligne, caractères de contrôle, lignes vides en trop',
        ConversationService::clean("  Ligne 1\r\n\r\n\r\n\r\nLigne\x07 2\u{200B}  ") === "Ligne 1\n\nLigne 2");
    $chat->giveConsent($A);
    $chat->giveConsent($A);
    check('accord donné (deux fois) : une seule ligne enregistrée', $chat->hasConsent($A)
        && $count('SELECT COUNT(*) FROM etsi_ia_accord WHERE user_id = :u', ['u' => $A]) === 1);

    // ================= Première question =================
    echo "\n--- Première question (nouvelle conversation) ---\n";
    $first = "Bonjour, j'ai 58 ans et je prends de l'amlodipine 5 mg pour la tension.\r\nEt si j'arrête mon traitement ?";
    $firstClean = str_replace("\r\n", "\n", $first);
    mockQueue($mock, [$answer([
        'reponse'     => "### Compréhension de la situation\nVous envisagez d'arrêter l'amlodipine.\n\n### Conclusion\nParlez-en à votre médecin.",
        'titre'       => "Arrêt de l'<b>amlodipine</b>",
        'memoire'     => ['Âge : 58 ans', 'Traitement : amlodipine 5 mg (tension)', 'Âge : 58 ans', '<i>Hypertension</i> traitée', ''],
        'suggestions' => ["Et si j'arrête d'un coup ?", 'Quels signes surveiller ?', 'Quels signes surveiller ?', 'Et si je réduis la dose ?', 'Une quatrième ?'],
    ])]);
    [$r, $e] = $send($chat, $A, 0, $first);
    $requests = mockRequests($mock);
    check('réponse reçue et enregistrée', $r !== null, $code($e));
    $conv = $r['conversation'] ?? null;
    $convA = $conv?->getId() ?? 0;
    $created[] = $convA;
    check('nouvelle conversation rattachée au compte', $convA > 0 && $conv->getUserId() === $A);
    check('titre proposé par Gemini, sans balise', $conv?->getTitre() === "Arrêt de l'amlodipine", (string) $conv?->getTitre());
    check('mémoire : faits sans doublon, sans vide ni balise',
        $conv?->getMemoire() === ['Âge : 58 ans', 'Traitement : amlodipine 5 mg (tension)', 'Hypertension traitée'],
        json_encode($conv?->getMemoire(), JSON_UNESCAPED_UNICODE));
    check('suggestions : 3 au plus, sans doublon',
        ($r['assistant'] ?? null)?->getSuggestions() === ["Et si j'arrête d'un coup ?", 'Quels signes surveiller ?', 'Et si je réduis la dose ?']);
    check('réponse gardée en Markdown (la page l\'affiche comme du texte)', str_starts_with((string) ($r['assistant'] ?? null)?->getContenu(), '### Compréhension'));
    check('modèle noté sur la réponse', ($r['assistant'] ?? null)?->getModele() === 'modele-a');
    $stored = $conv ? $chat->messages($conv) : [];
    check('base : la question puis la réponse, dans l\'ordre', array_map(fn($m) => $m->getRole(), $stored) === ['user', 'assistant']);
    check('base : question enregistrée nettoyée (fins de ligne unifiées)', ($stored[0] ?? null)?->getContenu() === $firstClean);
    $call = $lastCall($A);
    check('journal : appel « ok » avec le modèle et les jetons, sans le texte',
        ($call['statut'] ?? '') === 'ok' && $call['modele'] === 'modele-a' && (int) $call['jetons'] === 42, json_encode($call));
    $request = $requests[0] ?? [];
    $json = json_encode($request['body'] ?? [], JSON_UNESCAPED_UNICODE);
    check('une seule demande envoyée à Gemini', count($requests) === 1, (string) count($requests));
    check('demande : un seul tour, la question', $turns($request) === [['user', $firstClean]], json_encode($turns($request), JSON_UNESCAPED_UNICODE));
    check('demande : consignes de l\'assistant, aucun fait connu au départ',
        str_contains($system($request), 'What-If') && str_contains($system($request), "(from earlier messages)\n(none yet)")
        && str_contains($system($request), 'conversation language chosen by the user: French'));
    check('demande : réponse JSON imposée par le schéma de l\'assistant',
        ($request['body']['generationConfig']['responseMimeType'] ?? '') === 'application/json'
        && array_keys($request['body']['generationConfig']['responseSchema']['properties'] ?? []) === ['urgence', 'reponse', 'titre', 'memoire', 'suggestions']);
    check('demande : ni le nom, ni l\'e-mail, ni l\'identifiant du compte',
        !str_contains($json, $a['email']) && !str_contains($json, 'Test What-If') && !preg_match('/"(id|user|user_id|userId|email|nom)"\s*:/', $json));

    // ================= Question suivante =================
    echo "\n--- Question suivante : historique et mémoire ---\n";
    mockQueue($mock, [$answer([
        'reponse' => 'Un arrêt brutal peut faire remonter la tension.',
        'titre'   => "Arrêt brutal de l'amlodipine",
        'memoire' => ['Âge : 58 ans', 'Traitement : amlodipine 5 mg (tension)', 'Scénario : arrêt brutal'],
    ])]);
    [$r, $e] = $send($chat, $A, $convA, "et si je l'arrête d'un coup ?");
    $request = mockRequests($mock)[0] ?? [];
    $t = $turns($request);
    check('réponse reçue', $r !== null, $code($e));
    check('historique renvoyé : question, réponse, nouvelle question (rôles user / model / user)',
        array_column($t, 0) === ['user', 'model', 'user'] && $t[0][1] === $firstClean
        && str_starts_with($t[1][1], '### Compréhension') && $t[2][1] === "et si je l'arrête d'un coup ?",
        json_encode(array_column($t, 0)));
    check('faits retenus renvoyés dans les consignes',
        str_contains($system($request), "- Âge : 58 ans\n- Traitement : amlodipine 5 mg (tension)\n- Hypertension traitée"));
    $conv = $chat->find($A, $convA);
    check('même conversation, 4 messages', ($r['conversation'] ?? null)?->getId() === $convA && $messageCount($convA) === 4);
    check('titre mis à jour pendant les premiers échanges', $conv?->getTitre() === "Arrêt brutal de l'amlodipine", (string) $conv?->getTitre());
    check('mémoire remplacée par la liste mise à jour', $conv?->getMemoire() === ['Âge : 58 ans', 'Traitement : amlodipine 5 mg (tension)', 'Scénario : arrêt brutal']);
    check('liste de suggestions vide acceptée', ($r['assistant'] ?? null)?->getSuggestions() === []);

    // ================= Séparation entre comptes =================
    echo "\n--- Séparation entre deux comptes ---\n";
    $chat->giveConsent($B);
    mockQueue($mock);
    check('autre compte : conversation introuvable', $chat->find($B, $convA) === null);
    check('autre compte : historique vide', $chat->conversations($B) === []);
    [, $e] = $send($chat, $B, $convA, 'Je continue cette conversation');
    check('autre compte : envoi dans cette conversation refusé (« not_found »)', $code($e) === 'not_found', $code($e));
    check('autre compte : suppression refusée', $chat->delete($B, $convA) === false);
    check('conversation intacte pour son propriétaire', $chat->find($A, $convA) !== null && $messageCount($convA) === 4);
    [, $e] = $send($chat, $A, 2147483000, 'Conversation inexistante');
    check('conversation inexistante : « not_found »', $code($e) === 'not_found', $code($e));
    check('aucune de ces demandes n\'est partie vers Gemini', mockRequests($mock) === []);

    // ================= Erreurs de Gemini =================
    echo "\n--- Erreurs de Gemini : rien n'est enregistré ---\n";
    $memory = $chat->find($A, $convA)?->getMemoire();
    mockQueue($mock, [['status' => 400, 'message' => 'Invalid JSON payload received.']]);
    [, $e] = $send($chat, $A, $convA, 'Question qui échoue');
    check('demande refusée par Google : erreur « invalid_request »', $code($e) === 'invalid_request', $code($e));
    check('aucun message ajouté, mémoire inchangée', $messageCount($convA) === 4 && $chat->find($A, $convA)?->getMemoire() === $memory);
    check('journal : l\'échec est noté avec son code', ($lastCall($A)['statut'] ?? '') === 'invalid_request');
    $conversations = count($chat->conversations($A));
    mockQueue($mock, [['blocked' => 'SAFETY']]);
    [, $e] = $send($chat, $A, 0, 'Nouvelle conversation bloquée');
    check('demande bloquée : erreur « blocked », aucune conversation créée',
        $code($e) === 'blocked' && count($chat->conversations($A)) === $conversations, $code($e));
    mockQueue($mock, [$answer(['reponse' => '   '])]);
    [, $e] = $send($chat, $A, $convA, 'Réponse vide');
    check('réponse vide : « bad_response », rien n\'est enregistré', $code($e) === 'bad_response' && $messageCount($convA) === 4, $code($e));
    check('journal : « bad_response » noté', ($lastCall($A)['statut'] ?? '') === 'bad_response');

    // ================= Limites par compte =================
    echo "\n--- Limites par compte ---\n";
    mockQueue($mock);
    $minute = $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u AND type = 'assistant' AND created_at >= NOW() - INTERVAL 1 MINUTE", ['u' => $A]);
    [, $e] = $send($service(['WHATIF_MAX_PER_MINUTE' => (string) $minute]), $A, $convA, 'Encore une question');
    check("limite par minute atteinte ($minute appels, réussis ou non) : « user_rate » avec un délai",
        $code($e) === 'user_rate' && $e->retryAfter >= 1 && $e->retryAfter <= 61, $code($e) . ' ' . ($e?->retryAfter ?? ''));
    $day = $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u AND type = 'assistant' AND statut = 'ok' AND created_at >= NOW() - INTERVAL 1 DAY", ['u' => $A]);
    [, $e] = $send($service(['WHATIF_MAX_PER_DAY' => (string) $day]), $A, $convA, 'Encore une question');
    check("limite du jour atteinte ($day réponses) : « user_daily »", $code($e) === 'user_daily' && $e->retryAfter >= 60, $code($e));
    check('aucune demande envoyée à Gemini', mockRequests($mock) === []);
    check('l\'autre compte n\'est pas concerné par ces limites',
        $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u", ['u' => $B]) === 0);

    // ================= Urgence =================
    echo "\n--- Urgence signalée ---\n";
    mockQueue($mock, [
        $answer(['urgence' => true, 'reponse' => '**Appelez le SAMU (190) maintenant.**', 'memoire' => ['Douleur dans la poitrine depuis 20 minutes']]),
        $answer(['urgence' => false, 'reponse' => 'Suite de la conversation.', 'memoire' => ['Douleur dans la poitrine depuis 20 minutes']]),
    ]);
    [$r, $e] = $send($chat, $A, $convA, "J'ai une douleur dans la poitrine depuis 20 minutes");
    check('réponse marquée urgente, conversation aussi', $r !== null && $r['assistant']->hasUrgence() && $r['conversation']->hasUrgence(), $code($e));
    [$r, $e] = $send($chat, $A, $convA, 'Ça va mieux');
    check('urgence gardée sur la conversation après une réponse normale',
        $r !== null && !$r['assistant']->hasUrgence() && $r['conversation']->hasUrgence(), $code($e));
    $stored = $chat->messages($chat->find($A, $convA));
    check('base : l\'urgence reste notée sur la bonne réponse', ($stored[5] ?? null)?->hasUrgence() === true && ($stored[7] ?? null)?->hasUrgence() === false);

    // ================= Nettoyage de la réponse =================
    echo "\n--- Réponse de Gemini vérifiée avant l'enregistrement ---\n";
    mockQueue($mock, [$answer([
        'reponse'     => '  <b>Texte</b> & **gras**  ',
        'titre'       => "  Titre\n<i>sur</i>   deux lignes " . str_repeat('x', 100),
        'memoire'     => array_merge([str_repeat('m', 300)], array_map(fn($i) => "Fait $i", range(1, 15))),
        'suggestions' => [str_repeat('s', 200), 7, ['liste'], null],
    ])]);
    [$r, $e] = $send($chat, $A, 0, 'Nouvelle conversation pour le nettoyage');
    $created[] = ($r['conversation'] ?? null)?->getId() ?? 0;
    check('réponse reçue', $r !== null, $code($e));
    check('titre sur une ligne, sans balise, 80 caractères au plus',
        ($r['conversation'] ?? null)?->getTitre() === mb_substr('Titre sur deux lignes ' . str_repeat('x', 100), 0, 80));
    $facts = ($r['conversation'] ?? null)?->getMemoire() ?? [];
    check('mémoire : 12 faits au plus, 200 caractères chacun', count($facts) === 12 && $facts[0] === str_repeat('m', 200) && $facts[11] === 'Fait 11',
        count($facts) . ' faits');
    check('suggestions : 140 caractères au plus, valeurs non textuelles écartées',
        ($r['assistant'] ?? null)?->getSuggestions() === [str_repeat('s', 140), '7']);
    check('texte de la réponse gardé tel quel (affiché comme du texte, jamais comme du HTML)',
        ($r['assistant'] ?? null)?->getContenu() === '<b>Texte</b> & **gras**');
    mockQueue($mock, [$answer(['titre' => '  <b></b> '])]);
    $line = 'Que se passe-t-il si je saute le petit-déjeuner tous les jours pendant un mois entier ?';
    [$r, $e] = $send($chat, $A, 0, $line . "\nDeuxième ligne");
    $created[] = ($r['conversation'] ?? null)?->getId() ?? 0;
    check('titre vide : début de la première ligne du message',
        ($r['conversation'] ?? null)?->getTitre() === rtrim(mb_substr($line, 0, 57)) . '…', (string) ($r['conversation'] ?? null)?->getTitre());
    check('message en français, langue choisie français : réponse en français demandée, avec les titres français',
        str_contains($system(mockRequests($mock)[0] ?? []), 'The user chose French as the language of this conversation. Write everything in French')
        && str_contains($system(mockRequests($mock)[0] ?? []), implode(' | ', AssistantPrompt::HEADINGS['fr'])));

    // Réponse sur une seule ligne, titres anglais, texte français (cas relevés avec le vrai Gemini)
    $collapsed = '### Compréhension de la situation Vous remplacez le sucre par du miel. ### Risks Le miel fait monter la glycémie '
        . 'comme le sucre. ### Precautions Comptez-le dans vos glucides.';
    mockQueue($mock, [$answer(['reponse' => $collapsed, 'suggestions' => ['Et si je prends de la stévia ? z', 'Quels signes surveiller ?']])]);
    [$r, $e] = $send($chat, $A, 0, 'ماذا لو عوضت السكر بالعسل؟');
    $convAr = ($r['conversation'] ?? null)?->getId() ?? 0;
    $created[] = $convAr;
    $request = mockRequests($mock)[0] ?? [];
    check('message en arabe, langue choisie français : le message est compris, la réponse est demandée en français',
        str_contains($system($request), 'The user chose French as the language of this conversation. Write everything in French')
        && str_contains($system($request), implode(' | ', AssistantPrompt::HEADINGS['fr']))
        && !str_contains($system($request), 'Write everything in Arabic'), $code($e));
    check('titres collés au texte remis sur leur propre ligne, dans la langue du texte de la réponse',
        ($r['assistant'] ?? null)?->getContenu() === "### Compréhension de la situation\nVous remplacez le sucre par du miel.\n\n### Risques\n"
        . "Le miel fait monter la glycémie comme le sucre.\n\n### Précautions\nComptez-le dans vos glucides.", (string) ($r['assistant'] ?? null)?->getContenu());
    check('suggestion : caractères égarés après le « ? » retirés',
        ($r['assistant'] ?? null)?->getSuggestions() === ['Et si je prends de la stévia ?', 'Quels signes surveiller ?']);
    mockQueue($mock, [$answer([])]);
    $send($chat, $A, $convAr, 'ok');
    $request = mockRequests($mock)[0] ?? [];
    check('message sans langue nette (« ok ») : la langue choisie est imposée, avec ses seuls titres',
        str_contains($system($request), 'The user chose French as the language') && str_contains($system($request), implode(' | ', AssistantPrompt::HEADINGS['fr']))
        && !str_contains($system($request), implode(' | ', AssistantPrompt::HEADINGS['en'])));
    // Langue changée en cours de conversation (menu de langue) : même conversation, réponse dans la nouvelle langue
    mockQueue($mock, [$answer(['reponse' => 'رد تجريبي'])]);
    [$r, $e] = $send($chat, $A, $convAr, 'What if I replace honey with dates?', 'ar');
    $request = mockRequests($mock)[0] ?? [];
    check('langue changée pour l\'arabe, message en anglais : même conversation, réponse en arabe demandée avec les titres arabes',
        ($r['conversation'] ?? null)?->getId() === $convAr
        && str_contains($system($request), 'The user chose Arabic as the language of this conversation. Write everything in Arabic (simple Modern Standard Arabic)')
        && str_contains($system($request), implode(' | ', AssistantPrompt::HEADINGS['ar'])) && count($turns($request)) > 1, $code($e));
    // Mot hébreu glissé dans une suggestion arabe : cas relevé avec le vrai Gemini
    mockQueue($mock, [$answer([
        'reponse'     => 'Attendre 30 à 60 minutes бы après le comprimé. Les β-bloquants (5 µg) ne sont pas concernés.',
        'suggestions' => ['كم يجب أن أنتظر בדיוק قبل شرب القهوة؟', 'Это?'],
    ])]);
    [$r, $e] = $send($chat, $A, $convAr, 'et le café ?');
    check('mots d\'une écriture inattendue retirés (hébreu, cyrillique), lettres grecques et symboles gardés',
        ($r['assistant'] ?? null)?->getContenu() === 'Attendre 30 à 60 minutes après le comprimé. Les β-bloquants (5 µg) ne sont pas concernés.'
        && ($r['assistant'] ?? null)?->getSuggestions() === ['كم يجب أن أنتظر قبل شرب القهوة؟'],
        $code($e) . ' ' . (string) ($r['assistant'] ?? null)?->getContenu() . ' ' . json_encode(($r['assistant'] ?? null)?->getSuggestions(), JSON_UNESCAPED_UNICODE));
    check('langue reconnue : arabe, français (même sans accents), anglais, ou rien de net',
        AssistantPrompt::language('ماذا لو توقفت عن الدواء؟') === 'ar' && AssistantPrompt::language('et si jarrete mon traitemnt pcq je me sens mieu') === 'fr'
        && AssistantPrompt::language('What if I skip my pills?') === 'en' && AssistantPrompt::language('ok') === null && AssistantPrompt::language('120/80') === null);
    check('titre plus long commençant par un titre connu : gardé tel quel',
        AssistantPrompt::tidy("### Conséquences possibles à court terme\nLa tension remonte.") === "### Conséquences possibles à court terme\nLa tension remonte.");
    check('titre connu avec une lettre de travers : corrigé (cas relevé en arabe)',
        AssistantPrompt::tidy("### العوامل المؤترة\nتختلف النتيجة حسب نوع الدواء.") === "### العوامل المؤثرة\nتختلف النتيجة حسب نوع الدواء.");
    check('texte sans titre : inchangé', AssistantPrompt::tidy("Bonjour ! Le dièse ## reste dans la phrase.") === "Bonjour ! Le dièse ## reste dans la phrase.");

    // ================= Longue conversation =================
    echo "\n--- Longue conversation : 20 derniers messages, titre stable ---\n";
    $convB = 0;
    $ok = 0;
    for ($i = 1; $i <= 11; $i++) {
        mockQueue($mock, [$answer(['reponse' => "Answer $i", 'titre' => "Title $i", 'memoire' => ["Fact $i"]])]);
        [$r, $e] = $send($chat, $B, $convB, "Question $i", 'en');
        if ($r !== null) {
            $ok++;
            $convB = $r['conversation']->getId();
        }
    }
    $created[] = $convB;
    check('11 échanges enregistrés (22 messages)', $ok === 11 && $messageCount($convB) === 22, "$ok réponses");
    mockQueue($mock, [$answer(['reponse' => 'Answer 12', 'titre' => 'Title 12', 'memoire' => ['Fact 12']])]);
    [$r, $e] = $send($chat, $B, $convB, 'Question 12', 'en');
    $request = mockRequests($mock)[0] ?? [];
    $texts = array_column($turns($request), 1);
    check('12e question : les 20 derniers messages puis la question (21 tours)',
        count($texts) === 21 && $texts[0] === 'Question 2' && $texts[19] === 'Answer 11' && $texts[20] === 'Question 12',
        count($texts) . ' tours, premier : ' . ($texts[0] ?? ''));
    check('les faits retenus accompagnent la fenêtre de messages', str_contains($system($request), "- Fact 11\n"));
    check('langue choisie transmise (anglais)', str_contains($system($request), 'The user chose English as the language of this conversation'));
    check('titre stable après les 3 premiers échanges', $chat->find($B, $convB)?->getTitre() === 'Title 3', (string) $chat->find($B, $convB)?->getTitre());
    check('historique du compte : la conversation la plus récente en premier',
        ($chat->conversations($B)[0] ?? null)?->getId() === $convB && count($chat->conversations($A)) === 4);

    // ================= Dictée vocale =================
    echo "\n--- Dictée vocale (transcription par Gemini, jamais enregistrée) ---\n";
    $voiceCalls = fn(int $user, string $status): int
        => $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u AND type = 'voix' AND statut = :s", ['u' => $user, 's' => $status]);
    $messagesOf = fn(int $user): int
        => $count('SELECT COUNT(*) FROM etsi_ia_message m JOIN etsi_ia_conversation c ON c.id = m.conversation_id WHERE c.user_id = :u', ['u' => $user]);
    $clip = $wav(1.6);
    check('durée d\'un WAV lue dans son en-tête (mono 16 kHz, stéréo 44,1 kHz, bloc LIST avant les données)',
        abs((float) ConversationService::wavSeconds($clip) - 1.6) < 0.001
        && abs((float) ConversationService::wavSeconds($wav(2.0, 44100, 2)) - 2.0) < 0.001
        && abs((float) ConversationService::wavSeconds($wav(1.0, 16000, 1, 16, 1, 'LIST' . pack('V', 4) . 'INFO')) - 1.0) < 0.001);
    check('formats refusés : autre fichier, WAV 8 bits, WAV en nombres flottants, fichier tronqué',
        ConversationService::wavSeconds('ID3' . str_repeat("\0", 100)) === null && ConversationService::wavSeconds($wav(1.0, 16000, 1, 8)) === null
        && ConversationService::wavSeconds($wav(1.0, 16000, 1, 32, 3)) === null && ConversationService::wavSeconds(substr($clip, 0, 30)) === null);
    mockQueue($mock);
    $wrong = [];
    $cases = [
        'vide'               => ['', 'audio_empty'],
        'pas un WAV'         => ['bonjour', 'audio_format'],
        'WAV 8 bits'         => [$wav(1.0, 16000, 1, 8), 'audio_format'],
        'trop court (0,2 s)' => [$wav(0.2), 'audio_empty'],
        'plus de 60 s'       => [$wav(62), 'audio_too_long'],
        'plus de 2,2 Mo'     => [str_repeat('a', ConversationService::VOICE_BYTES_MAX + 2048), 'audio_too_long'],
    ];
    foreach ($cases as $label => [$audio, $expected]) {
        [, $e] = $transcribe($chat, $B, $audio);
        if ($code($e) !== $expected) {
            $wrong[] = "$label : " . $code($e);
        }
    }
    check('enregistrements refusés avant Gemini : vide, autre format, trop court, trop long, trop lourd', !$wrong, implode(' ; ', $wrong));
    [, $e] = $transcribe(new ConversationService($db, new GeminiClient(new GeminiConfig(['GEMINI_BASE_URL' => $mock['url']], []))), $B, $clip);
    check('dictée sans clé Gemini : erreur « not_configured »', $code($e) === 'not_configured', $code($e));
    check('aucune de ces dictées n\'est partie vers Gemini ni n\'a été notée au journal',
        mockRequests($mock) === [] && $count("SELECT COUNT(*) FROM etsi_ia_appel WHERE user_id = :u AND type = 'voix'", ['u' => $B]) === 0);

    $before = $messagesOf($B);
    mockQueue($mock, [['answer' => ['transcription' => "  ماذا لو توقفت عن دواء الضغط؟\r\n", 'langue' => 'ar']]]);
    [$r, $e] = $transcribe($chat, $B, $clip);
    $request = mockRequests($mock)[0] ?? [];
    $parts = (array) ($request['body']['contents'][0]['parts'] ?? []);
    check('arabe reconnu (interface en anglais) : texte arabe rendu tel quel, nettoyé, langue « ar »',
        ($r['text'] ?? null) === 'ماذا لو توقفت عن دواء الضغط؟' && ($r['langue'] ?? null) === 'ar', $code($e) . ' ' . json_encode($r, JSON_UNESCAPED_UNICODE));
    check('demande : un seul tour, la consigne puis l\'enregistrement (inlineData audio/wav, octets identiques)',
        count((array) ($request['body']['contents'] ?? [])) === 1 && ($parts[0]['text'] ?? '') === 'Transcribe this voice message.'
        && ($parts[1]['inlineData']['mimeType'] ?? '') === 'audio/wav' && base64_decode((string) ($parts[1]['inlineData']['data'] ?? ''), true) === $clip);
    check('demande rapide : modèle léger (« modele-b ») avant le modèle principal, réflexion minimale',
        ($request['model'] ?? '') === 'modele-b'
        && ($request['body']['generationConfig']['thinkingConfig']['thinkingLevel'] ?? '') === 'minimal', (string) ($request['model'] ?? ''));
    check('demande : transcription mot pour mot sans traduction, sans la langue de l\'interface, réponse JSON imposée',
        str_contains($system($request), 'Never translate') && !str_contains($system($request), 'The user chose')
        && array_keys($request['body']['generationConfig']['responseSchema']['properties'] ?? []) === ['transcription', 'langue']);
    check('demande : arabe et dialecte toujours en lettres arabes (jamais d\'arabizi), chaque partie d\'une phrase mélangée dans sa langue',
        str_contains($system($request), 'always written in Arabic script') && str_contains($system($request), 'never use digits as letters')
        && str_contains($system($request), 'each part stays in the language in which it was spoken'));
    check('journal : dictée notée (type « voix », « ok ») ; rien n\'est ajouté aux conversations',
        $voiceCalls($B, 'ok') === 1 && $messagesOf($B) === $before);
    $mixed = "J'ai mal à la tête و عندي سخانة، et si je prends du paracétamol ?";
    mockQueue($mock, [['answer' => ['transcription' => $mixed, 'langue' => 'fr']]]);
    [$r, $e] = $transcribe($chat, $B, $clip);
    check('mélange de langues (français et dialecte tunisien) : texte gardé tel quel', ($r['text'] ?? null) === $mixed && ($r['langue'] ?? null) === 'fr', $code($e));
    mockQueue($mock, [['answer' => ['transcription' => '¿Qué pasa si dejo mi medicamento?', 'langue' => 'other']]]);
    [$r, $e] = $transcribe($chat, $B, $clip);
    check('autre langue : texte rendu avec la langue « other » (la page demande de vérifier le texte)',
        ($r['text'] ?? null) === '¿Qué pasa si dejo mi medicamento?' && ($r['langue'] ?? null) === 'other', $code($e));
    mockQueue($mock, [['answer' => ['transcription' => 'What if I stop my pills?', 'langue' => 'english']]]);
    [$r, $e] = $transcribe($chat, $B, $clip);
    check('langue renvoyée sous une forme inattendue : déduite du texte (« en »)', ($r['langue'] ?? null) === 'en', $code($e) . ' ' . json_encode($r));
    mockQueue($mock, [['answer' => ['transcription' => '', 'langue' => 'none']]]);
    [, $e] = $transcribe($chat, $B, $clip);
    check('aucune parole reconnue : erreur « audio_empty », notée au journal', $code($e) === 'audio_empty' && $voiceCalls($B, 'audio_empty') === 1, $code($e));
    mockQueue($mock, [['status' => 400, 'message' => 'Unsupported audio']]);
    [, $e] = $transcribe($chat, $B, $clip);
    check('dictée refusée par Gemini : code transmis (« invalid_request ») et noté au journal',
        $code($e) === 'invalid_request' && $voiceCalls($B, 'invalid_request') === 1, $code($e));
    // 6 dictées notées dans la minute : 2 de plus atteignent la limite (8 par minute), la suivante est refusée
    mockQueue($mock, [['answer' => ['transcription' => 'Un', 'langue' => 'fr']], ['answer' => ['transcription' => 'Deux', 'langue' => 'fr']]]);
    $transcribe($chat, $B, $clip);
    $transcribe($chat, $B, $clip);
    [, $e] = $transcribe($chat, $B, $clip);
    check('9e dictée en moins d\'une minute : refus « voice_rate » avec un délai, sans appel à Gemini',
        $code($e) === 'voice_rate' && $e instanceof AssistantException && $e->retryAfter >= 1 && $e->retryAfter <= 61 && count(mockRequests($mock)) === 2,
        $code($e) . ' ' . count(mockRequests($mock)));
    mockQueue($mock, [$answer(['reponse' => 'Answer 13'])]);
    [$r, $e] = $send($chat, $B, $convB, 'Question 13', 'en');
    check('les dictées ne comptent pas dans la limite des messages de l\'assistant', $r !== null, $code($e));

    // ================= Suppression et accord =================
    echo "\n--- Suppression et retrait de l'accord ---\n";
    check('suppression par le propriétaire', $chat->delete($A, $convA));
    check('messages supprimés avec la conversation', $messageCount($convA) === 0 && $chat->find($A, $convA) === null);
    check('deuxième suppression : rien à supprimer', !$chat->delete($A, $convA));
    $chat->withdrawConsent($A);
    mockQueue($mock);
    [, $e] = $send($chat, $A, 0, 'Encore là ?');
    check('accord retiré : nouvel envoi refusé (« consent »), rien n\'est envoyé',
        !$chat->hasConsent($A) && $code($e) === 'consent' && mockRequests($mock) === [], $code($e));
    check('accord retiré : les conversations restantes sont gardées', count($chat->conversations($A)) === 3);
    mockQueue($mock);
    [, $e] = $transcribe($chat, $A, $wav(1.0));
    check('accord retiré : dictée refusée (« consent »), rien n\'est envoyé', $code($e) === 'consent' && mockRequests($mock) === [], $code($e));

    // ================= Statistiques =================
    echo "\n--- Statistiques du backoffice ---\n";
    $stats = ConversationService::stats($db);
    check('tous les compteurs présents',
        array_keys($stats) === ['conversations', 'users', 'questions', 'urgences', 'calls_24h', 'ok_24h', 'avg_ms', 'errors_24h']);
    check('erreurs des dernières 24 h regroupées par code',
        ($stats['errors_24h']['invalid_request'] ?? 0) >= 1 && ($stats['errors_24h']['blocked'] ?? 0) >= 1 && ($stats['errors_24h']['bad_response'] ?? 0) >= 1,
        json_encode($stats['errors_24h']));
    check('appels réussis comptés parmi tous les appels (21 réussis et 3 échecs pendant ce test)',
        $stats['ok_24h'] >= 21 && $stats['calls_24h'] >= $stats['ok_24h'] + 3, json_encode([$stats['ok_24h'], $stats['calls_24h']]));
    $json = json_encode($stats, JSON_UNESCAPED_UNICODE);
    check('aucun texte de conversation dans les statistiques', !str_contains($json, 'amlodipine') && !str_contains($json, 'Question'));
} finally {
    deleteTestUsers($db, [$A, $B]);
}

echo "\n--- Nettoyage ---\n";
$left = $count('SELECT COUNT(*) FROM utilisateur WHERE id IN (:a, :b)', ['a' => $A, 'b' => $B]);
foreach (['etsi_ia_conversation', 'etsi_ia_appel', 'etsi_ia_accord'] as $table) {
    $left += $count("SELECT COUNT(*) FROM $table WHERE user_id IN (:a, :b)", ['a' => $A, 'b' => $B]);
}
$created = array_values(array_filter($created));
foreach ($created as $id) {
    $left += $messageCount($id);
}
check('comptes de test supprimés avec leurs conversations, messages, appels et accords', $left === 0 && count($created) === 5, "$left lignes restantes");
finish();
