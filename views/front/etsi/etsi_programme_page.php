<?php
/**
 * views/front/etsi/etsi_programme_page.php
 * Page « Mon programme » du module What-If, en 2 parties affichées une à la fois :
 *  1. Mon programme : etsi_programme.php (même dossier) ;
 *  2. Mon suivi : etsi_suivi.php (même dossier).
 * Les 2 liens en haut (#partie-programme, #partie-suivi) changent la partie visible sans recharger la page
 * (assets/front/js/etsi-parties.js) ; sans JavaScript, les 2 parties restent l'une sous l'autre.
 * Sans programme : invitation à remplir le formulaire (index.php?page=etsi_programme_form).
 * Variables : $part (partie affichée en premier), $programme (ProgrammeModel|null), $programmes, $suivis,
 *             $period, $editing, $old, $errors, $flash, $journal (programmes terminés : ProgrammeController::journalOf)
 * Programme terminé : encadré de fin (bilan, nouveau programme pré-rempli) ; journal des programmes terminés en bas.
 */
$parts = ['programme' => 'icofont-dashboard-web', 'suivi' => 'icofont-chart-line'];

// Outils d'affichage communs aux 2 parties : décimal (1,5), entier avec séparateur de milliers (2 070)
$num = fn($v, int $dec = 1): string => rtrim(rtrim(number_format((float) $v, $dec, $lang === 'fr' ? ',' : '.', ' '), '0'), ',.');
$int = fn($v): string => number_format((int) round((float) $v), 0, '', $lang === 'fr' ? "\u{202F}" : ',');   // espace insécable en français
$list = fn($items): array => array_values(array_filter((array) $items, fn($x) => is_string($x) && trim($x) !== ''));
$opt = fn(string $key, $value): string => $t['etsi_o_' . $key . '_' . $value] ?? (string) $value;
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once LABTRACK_PATH . '/views/front/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/front/css/what-if.css')) ?>">
</head>
<body id="top">
<?php require_once LABTRACK_PATH . '/views/front/includes/spinner.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/navbar.php'; ?>

<section class="page-title bg-1 lt-wi-hero">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= $t['mod_etsi'] ?></span>
                    <h1 class="mb-2 text-lg"><?= $t['etsi_p_title'] ?></h1>
                    <p class="lt-hero-intro mb-0"><?= $t['etsi_v_intro'] ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section lt-wi-section">
    <div class="container"<?= $programme ? ' data-parts data-part-default="' . e($part) . '"' : '' ?>>
        <?php require LABTRACK_PATH . '/views/front/etsi/module_nav.php'; ?>

        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?php if (!$programme): ?>
            <div class="lt-part-empty">
                <i class="icofont-heart-beat-alt" aria-hidden="true"></i>
                <h2><?= $t['etsi_part_empty_title'] ?></h2>
                <p><?= $t['etsi_part_empty'] ?></p>
                <a class="btn btn-main btn-round-full" href="index.php?page=etsi_programme_form"><i class="icofont-plus mr-1" aria-hidden="true"></i><?= $t['etsi_f_title'] ?></a>
            </div>
        <?php else: ?>
            <?php
            // Bilan d'un programme (ligne du journal) : semaines cochées, jours suivis, séances, poids de départ et de fin
            $logStats = function (array $entry) use ($t, $num): string {
                $p = $entry['programme'];
                $parts = [
                    sprintf($t['etsi_log_weeks'], count($p->getSemainesFaites()), $p->getDureeSemaines()),
                    sprintf($t['etsi_log_days'], $entry['jours'], $p->getDureeSemaines() * 7),
                    sprintf($t['etsi_log_sessions'], $entry['seances']),
                ];
                $html = implode(' · ', array_map('e', $parts));
                if ($entry['poids_debut'] !== null && $entry['poids_fin'] !== null) {
                    // Nombres isolés (<bdi>) : le signe et l'unité restent à leur place, même de droite à gauche
                    $delta = round($entry['poids_fin'] - $entry['poids_debut'], 1);
                    $signed = ($delta > 0 ? '+' : ($delta < 0 ? '−' : '')) . $num(abs($delta));
                    $html .= ' · ' . sprintf(e($t['etsi_end_weight']), '<bdi>' . $num($entry['poids_debut']) . '</bdi>', '<bdi>' . $num($entry['poids_fin']) . '</bdi>')
                        . ' ' . sprintf(e($t['etsi_log_delta']), '<bdi dir="ltr">' . $signed . '</bdi>');
                }
                return $html;
            };
            $dmy = fn(?string $ymd): string => $ymd ? date('d/m/Y', strtotime($ymd)) : '';
            $arrow = $dir === 'rtl' ? '←' : '→';   // du début à la fin, dans le sens de lecture
            $endedEntry = null;
            foreach ($journal as $entry) {
                if ($entry['programme']->getId() === $programme->getId()) {
                    $endedEntry = $entry;
                }
            }
            ?>
            <?php if ($endedEntry): ?>
                <!-- Programme terminé : bilan et nouveau programme (formulaire pré-rempli avec ses réponses) -->
                <section class="lt-ended mb-4" aria-labelledby="endedTitle">
                    <span class="lt-ended-icon" aria-hidden="true"><i class="icofont-medal"></i></span>
                    <div class="lt-ended-body">
                        <h2 id="endedTitle"><?= $t['etsi_end_title'] ?></h2>
                        <p class="mb-1"><?= sprintf($t['etsi_end_text'], $programme->getDureeSemaines(), $dmy($programme->getDateFin())) ?></p>
                        <p class="lt-ended-stats mb-0"><?= $logStats($endedEntry) ?></p>
                    </div>
                    <div class="lt-ended-actions">
                        <a class="btn btn-main btn-round-full" href="index.php?page=etsi_programme_form&amp;from=<?= $programme->getId() ?>"><i class="icofont-plus mr-1" aria-hidden="true"></i><?= $t['etsi_end_new'] ?></a>
                        <small><?= $t['etsi_end_hint'] ?></small>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Les 2 parties de la page : un lien par partie -->
            <nav class="lt-parts mb-4" aria-label="<?= e($t['etsi_part_nav']) ?>">
                <?php foreach ($parts as $key => $icon): ?>
                    <a href="#partie-<?= $key ?>" class="lt-part-link<?= $key === $part ? ' active' : '' ?>" data-part-link="<?= $key ?>"<?= $key === $part ? ' aria-current="true"' : '' ?>>
                        <span class="lt-part-icon" aria-hidden="true"><i class="<?= $icon ?>"></i></span>
                        <span class="lt-part-text">
                            <strong><?= $t['etsi_part_' . $key] ?></strong>
                            <small><?= $t['etsi_part_' . $key . '_sub'] ?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Partie 1 : mon programme -->
            <section class="lt-part" id="partie-programme" data-part="programme" tabindex="-1" aria-labelledby="partTitle-programme">
                <h2 class="sr-only" id="partTitle-programme"><?= $t['etsi_part_programme'] ?></h2>
                <?php require __DIR__ . '/etsi_programme.php'; ?>
            </section>

            <!-- Partie 2 : mon suivi -->
            <section class="lt-part" id="partie-suivi" data-part="suivi" tabindex="-1" aria-labelledby="partTitle-suivi">
                <h2 class="sr-only" id="partTitle-suivi"><?= $t['etsi_part_suivi'] ?></h2>
                <?php require __DIR__ . '/etsi_suivi.php'; ?>
            </section>

            <?php if ($journal): ?>
                <!-- Journal : programmes terminés, une ligne de bilan par programme, en lecture seule -->
                <section class="lt-log mt-4" aria-labelledby="logTitle">
                    <h4 id="logTitle" class="lt-section-title mb-1"><i class="icofont-history" aria-hidden="true"></i><?= $t['etsi_log_title'] ?></h4>
                    <p class="lt-note mb-3"><?= $t['etsi_log_intro'] ?></p>
                    <ol class="lt-log-list">
                        <?php foreach ($journal as $entry): $lp = $entry['programme']; $shown = $lp->getId() === $programme->getId(); ?>
                            <li class="lt-log-item<?= $shown ? ' is-shown' : '' ?>">
                                <span class="lt-log-date"><time datetime="<?= e(substr($lp->getCreatedAt(), 0, 10)) ?>"><?= $dmy(substr($lp->getCreatedAt(), 0, 10)) ?></time> <?= $arrow ?> <time datetime="<?= e((string) $lp->getDateFin()) ?>"><?= $dmy($lp->getDateFin()) ?></time></span>
                                <span class="lt-log-goal"><?= $opt('objectif', $lp->getObjectif()) ?> · <?= sprintf($t['etsi_p_weeks'], $lp->getDureeSemaines()) ?></span>
                                <span class="lt-log-stats"><?= $logStats($entry) ?></span>
                                <?php if ($shown): ?>
                                    <span class="lt-log-link is-current"><?= $t['etsi_log_shown'] ?></span>
                                <?php else: ?>
                                    <a class="lt-log-link" href="index.php?page=etsi_programme&amp;id=<?= $lp->getId() ?>"><?= $t['etsi_log_view'] ?> <i class="icofont-simple-right" aria-hidden="true"></i></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once LABTRACK_PATH . '/views/front/includes/footer.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/scripts.php'; ?>
<?php if ($programme): ?>
    <script src="<?= e(asset('assets/front/js/etsi-parties.js')) ?>"></script>
    <script src="<?= e(asset('assets/front/js/etsi-programme.js')) ?>"></script>
    <script src="<?= e(asset('assets/front/js/etsi-repas.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
