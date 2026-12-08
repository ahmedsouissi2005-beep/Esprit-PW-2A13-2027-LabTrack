<?php
/**
 * What-If/database/migrate.php
 * Migrations de la base du module « Et si… », en ligne de commande :
 *   php What-If/database/migrate.php            état, puis application des migrations en attente
 *   php What-If/database/migrate.php --status   état seulement
 * Base utilisée : celle du projet (config/database.php). Le site applique aussi tout seul les migrations
 * en attente, au premier passage sur le module : ce script permet de le faire (ou de vérifier) à l'avance.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Accès refusé');
}
require dirname(__DIR__) . '/bootstrap.php';
require_once LABTRACK_PATH . '/config/database.php';

$migrator = new WhatIfMigrator(Database::getConnexion());
$applied = $migrator->applied();
foreach ($migrator->available() as $version => $file) {
    echo (in_array($version, $applied, true) ? '[appliquée]  ' : '[en attente] ') . $version . "\n";
}
if (in_array('--status', array_slice($argv, 1), true)) {
    exit(0);
}
try {
    $done = $migrator->migrate();
} catch (Throwable $e) {
    fwrite(STDERR, "\n" . $e->getMessage() . "\n");
    exit(1);
}
echo $done === [] ? "\nBase déjà à jour.\n" : "\nAppliquée(s) : " . implode(', ', $done) . "\n";
