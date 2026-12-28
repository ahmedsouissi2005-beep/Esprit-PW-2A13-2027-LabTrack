<?php
/**
 * tests/etsi/run_all.php - lance tous les tests du module, puis affiche un résumé.
 *
 * Sans argument : les tests qui n'ont pas besoin d'Apache : textes des 3 langues, horloge, migrations de la base (dans des
 * bases temporaires), client Gemini face au serveur simulé, conversations de l'assistant et préparation des
 * programmes (MySQL démarré pour les migrations, les conversations et les programmes).
 * Avec l'adresse locale de index.php : aussi les tests HTTP de l'assistant, du programme et du backoffice
 * (Apache et MySQL démarrés). Aucun test n'appelle le vrai Gemini : ceux qui en ont besoin utilisent le serveur simulé.
 *
 * Lancer : php tests/etsi/run_all.php [http://localhost/<dossier du projet>/index.php]
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$url = isset($argv[1]) ? localUrl($argv[1]) : null;
$tests = ['texts_test.php', 'repas_ingredients_test.php', 'clock_test.php', 'migration_test.php', 'gemini_client_test.php', 'assistant_service_test.php', 'programme_generator_test.php'];
if ($url !== null) {
    array_push($tests, 'assistant_http_test.php', 'programme_http_test.php');
}
$codes = [];
foreach ($tests as $test) {
    echo "\n========== $test ==========\n";
    $command = [PHP_BINARY, __DIR__ . DIRECTORY_SEPARATOR . $test];
    if (str_contains($test, '_http_')) {
        $command[] = $url;
    }
    // Liste d'arguments : aucun passage par le shell, donc aucun souci d'espaces ou de guillemets.
    // La sortie du test (erreurs comprises) est relue et réaffichée ici, pour garder l'ordre même vers un fichier.
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($process)) {
        $codes[$test] = -1;
        continue;
    }
    fclose($pipes[0]);
    while (($line = fgets($pipes[1])) !== false) {
        echo $line;
    }
    fclose($pipes[1]);
    $codes[$test] = proc_close($process);
}
echo "\n========== Résumé ==========\n";
foreach ($codes as $test => $code) {
    check($test, $code === 0, "code de sortie $code");
}
if ($url === null) {
    echo "\nTests HTTP non lancés : ajouter l'adresse de index.php pour les lancer.\n";
}
finish();
