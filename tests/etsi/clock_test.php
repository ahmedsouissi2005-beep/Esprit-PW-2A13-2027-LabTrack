<?php
/**
 * tests/etsi/clock_test.php - horloge du module (WhatIfClock) : la date de LabTrack est celle de la Tunisie,
 * quel que soit le fuseau de PHP (Europe/Berlin dans XAMPP, une heure de plus en été) ou de MariaDB.
 * Aucune base de données n'est utilisée.
 *
 * Lancer : php tests/etsi/clock_test.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

echo "--- Date du jour\n";
WhatIfClock::freeze('2026-07-15 23:30');
check('23 h 30 à Tunis en été : encore le 15 juillet', WhatIfClock::today() === '2026-07-15');
check('au même instant, déjà le 16 juillet à Berlin (ancien calcul)', WhatIfClock::now()->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d') === '2026-07-16');
WhatIfClock::freeze('2026-12-31 23:59');
check('31 décembre 23 h 59 : même jour', WhatIfClock::today() === '2026-12-31');
WhatIfClock::freeze('2026-03-10 10:00');
check('il y a 30 jours (mois de 28 jours compris)', WhatIfClock::daysAgo(30) === '2026-02-08', WhatIfClock::daysAgo(30));
check('jours entre deux dates', WhatIfClock::daysBetween('2026-12-01', '2026-12-08') === 7 && WhatIfClock::daysBetween('2026-12-08', '2026-12-01') === -7);
check('passage à l’heure d’été en Europe sans effet', WhatIfClock::daysBetween('2026-03-28', '2026-03-30') === 2);
WhatIfClock::freeze(null);
check('heure réelle rendue', WhatIfClock::today() === (new DateTimeImmutable('now', new DateTimeZone('Africa/Tunis')))->format('Y-m-d'));

echo "\n--- Semaine en cours d'un programme\n";
$programme = ProgrammeModel::fromArray(['id' => 1, 'user_id' => 1, 'objectif' => 'forme', 'duree_semaines' => 4, 'created_at' => '2026-07-15 08:00:00']);
check('premier jour : semaine 1', $programme->getSemaineCourante('2026-07-15') === 1);
check('septième jour : encore semaine 1', $programme->getSemaineCourante('2026-07-21') === 1);
check('huitième jour : semaine 2', $programme->getSemaineCourante('2026-07-22') === 2);
check('après la fin : jamais au-delà de la durée', $programme->getSemaineCourante('2027-01-01') === 4);
check('date du jour avant le début : semaine 1', $programme->getSemaineCourante('2026-07-01') === 1);
WhatIfClock::freeze('2026-07-21 23:30');
check('23 h 30 le septième jour, heure de Tunis : semaine 1 (Berlin : déjà le huitième jour)', $programme->getSemaineCourante() === 1);
WhatIfClock::freeze(null);
$broken = ProgrammeModel::fromArray(['id' => 2, 'user_id' => 1, 'objectif' => 'forme', 'duree_semaines' => 4, 'created_at' => '']);
check('date de création illisible : semaine 1', $broken->getSemaineCourante('2026-07-30') === 1);
check('fin du programme : 4 semaines = 28 jours, dernier jour le 11/08', $programme->getDateFin() === '2026-08-11');
check('terminé seulement après le dernier jour (jamais si la date est illisible)', !$programme->isTermine('2026-08-11')
    && $programme->isTermine('2026-08-12') && !$programme->isTermine('2026-07-15') && !$broken->isTermine('2027-01-01'));

finish();
