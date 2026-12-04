<?php
/**
 * import_articles.php
 * Import des nouveaux articles depuis les sources officielles, en ligne de commande
 * (planificateur de tâches Windows, cron).
 * Exemple :  C:\xampp\php\php.exe C:\xampp\htdocs\www\LabTrack-infos-standalone\import_articles.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé');
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/controllers/FeedImporter.php';
require_once __DIR__ . '/controllers/AlertCalendar.php';

$result = FeedImporter::run(Database::getConnexion());
FeedImporter::markImported(Database::getConnexion());
echo $result['added'] . " nouvel(s) article(s) importé(s), " . $result['feeds_ok'] . " flux lu(s) correctement\n";
foreach ($result['report'] as $line) {
    echo '  ' . $line . "\n";
}
foreach ($result['errors'] as $err) {
    echo '  ERREUR ' . $err . "\n";
}

$db = Database::getConnexion();
echo intdiv(AlertCalendar::run($db), 3) . " journée(s) de santé ajoutée(s) en alerte (3 langues chacune)\n";
