<?php
/**
 * What-If/pages/front/etsi_programme_print.php
 * Programme bien-être imprimable (ou enregistré en PDF par le navigateur) :
 * estimations, repas et sport sur 7 jours, étapes hebdomadaires à cocher.
 * Variables : $programme (ProgrammeModel), $userName
 */
$p = $programme;
$c = $p->getContenu();
$est = $p->getEstimations();
$num = fn($v): string => rtrim(rtrim(number_format((float) $v, 1, $lang === 'fr' ? ',' : '.', ' '), '0'), ',.');
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once LABTRACK_PATH . '/views/front/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('What-If/assets/css/what-if.css')) ?>">
</head>
<body id="top" class="lt-print-page">
<?php require_once LABTRACK_PATH . '/views/front/includes/spinner.php'; ?>
<div class="lt-no-print"><?php require_once LABTRACK_PATH . '/views/front/includes/navbar.php'; ?></div>

<section class="section">
    <div class="container">
        <div class="lt-no-print d-flex flex-wrap justify-content-between align-items-center mb-4">
            <a class="lt-link" href="index.php?page=etsi_programme&amp;id=<?= $p->getId() ?>"><i class="icofont-simple-left mr-1"></i><?= $t['etsi_p_back_dashboard'] ?></a>
            <button type="button" class="btn btn-main btn-round-full" data-print><i class="icofont-print mr-1"></i><?= $t['fam_btn_print'] ?></button>
        </div>

        <div class="lt-plan">
            <div class="lt-plan-head">
                <img src="assets/front/images/logo-horizontal.png" alt="LabTrack" class="lt-logo">
                <div>
                    <h2 class="mb-0"><?= $t['etsi_p_title'] ?></h2>
                    <strong><?= e($userName) ?></strong> · <?= sprintf($t['rap_print_date'], date('d/m/Y')) ?> · <?= sprintf($t['etsi_p_weeks'], $p->getDureeSemaines()) ?>
                </div>
            </div>

            <p><?= e((string) ($c['resume'] ?? '')) ?></p>
            <p>
                <?php if (!empty($est['show_calories'])): ?>
                    <strong><?= (int) $est['kcal'] ?> kcal</strong> · <?= $t['etsi_p_macro_p'] ?> <?= (int) $est['proteines_g'] ?> g · <?= $t['etsi_p_macro_g'] ?> <?= (int) $est['glucides_g'] ?> g · <?= $t['etsi_p_macro_l'] ?> <?= (int) $est['lipides_g'] ?> g ·
                <?php endif; ?>
                <?php if (empty($est['eau_restriction'])): ?><?= $t['etsi_p_water'] ?> <strong><?= $num(($est['eau_ml'] ?? 0) / 1000) ?> L</strong> · <?php endif; ?>
                <?= $t['etsi_p_sleep'] ?> <strong><?= $num($est['sommeil_cible_h'] ?? 8) ?> h</strong> (<?= $t['etsi_p_bedtime'] ?> <?= e((string) ($est['coucher_conseille'] ?? '')) ?>)
            </p>

            <h4 class="lt-plan-moment"><?= $t['etsi_p_meals'] ?></h4>
            <table class="lt-plan-table mb-4">
                <tbody>
                <?php foreach ((array) ($c['nutrition']['jours'] ?? []) as $day): ?>
                    <tr>
                        <th style="width: 16%"><?= e((string) ($day['jour'] ?? '')) ?></th>
                        <td>
                            <?php foreach ((array) ($day['repas'] ?? []) as $meal): ?>
                                <div><strong><?= e((string) ($meal['moment'] ?? '')) ?> :</strong> <?= e((string) ($meal['plat'] ?? '')) ?> <small>(<?= e((string) ($meal['portions'] ?? '')) ?>)</small></div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h4 class="lt-plan-moment"><?= $t['etsi_p_sport'] ?></h4>
            <table class="lt-plan-table mb-4">
                <tbody>
                <?php foreach ((array) ($c['sport']['jours'] ?? []) as $day): ?>
                    <tr>
                        <th style="width: 16%"><?= e((string) ($day['jour'] ?? '')) ?></th>
                        <td>
                            <strong><?= e((string) ($day['titre'] ?? '')) ?></strong>
                            <?php if (empty($day['repos'])): ?> (<?= sprintf($t['etsi_p_minutes'], (int) ($day['duree_min'] ?? 0)) ?>)<?php endif; ?>
                            <?php foreach ((array) ($day['exercices'] ?? []) as $ex): ?>
                                <div><?= e((string) ($ex['nom'] ?? '')) ?> : <?= (int) ($ex['series'] ?? 0) ?> × <?= e((string) ($ex['repetitions'] ?? '')) ?>, <?= (int) ($ex['repos_s'] ?? 0) ?> s</div>
                            <?php endforeach; ?>
                        </td>
                        <td class="lt-plan-day"><span class="lt-plan-box"></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h4 class="lt-plan-moment"><?= $t['etsi_p_milestones'] ?></h4>
            <table class="lt-plan-table">
                <tbody>
                <?php foreach ((array) ($c['semaines'] ?? []) as $w): $n = (int) ($w['semaine'] ?? 0); ?>
                    <tr>
                        <td class="lt-plan-day"><?= $n ?></td>
                        <td><?= e((string) ($w['objectif'] ?? '')) ?></td>
                        <td class="lt-plan-day"><?= in_array($n, $p->getSemainesFaites(), true) ? '✓' : '<span class="lt-plan-box"></span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="lt-plan-foot"><?= $t['etsi_coach_disclaimer'] ?></p>
        </div>
    </div>
</section>

<?php require_once LABTRACK_PATH . '/views/front/includes/scripts.php'; ?>
</body>
</html>
