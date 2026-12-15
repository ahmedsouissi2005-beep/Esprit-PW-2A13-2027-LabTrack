<?php
/**
 * views/front/etsi/etsi_programme.php
 * Partie 1 de la page « Mon programme » (views/front/etsi/etsi_programme_page.php).
 * Présentation du plus important au plus détaillé, pour ne pas tout montrer d'un coup :
 *  1. barre d'outils : mes programmes, nouveau programme, imprimer, supprimer ;
 *  2. résumé : objectif, étape de la semaine et anneau de progression, puis les précautions ;
 *  3. cartes des chiffres clés : calories, eau, sommeil, sport ;
 *  4. onglets Alimentation · Sport · Hydratation · Sommeil (un jour à la fois, détails sur demande) ;
 *  5. recommandations : les 3 premières, les autres sur demande ;
 *  6. détails repliables : pourquoi ces chiffres, mon profil.
 * Les étapes hebdomadaires et le suivi des progrès sont dans la partie 2 (views/front/etsi/etsi_suivi.php).
 * Variables (de etsi_programme_page.php) : $programme (ProgrammeModel), $programmes, $num, $int, $list, $opt
 * Tous les textes venant de l'IA ou de l'utilisateur sont affichés avec e().
 */
$p = $programme;
$c = $p->getContenu();
$est = $p->getEstimations();
$prof = $p->getProfil();
$ended = $p->isTermine();                    // programme terminé : plus de « semaine en cours »
$week = $ended ? 0 : $p->getSemaineCourante();
$flags = (array) ($est['flags'] ?? []);
$showKcal = !empty($est['show_calories']);
$ratio = fn($now, $target): int => $target > 0 ? (int) max(0, min(100, round($now * 100 / $target))) : 0;

// Étape de la semaine en cours
$thisWeek = null;
foreach ((array) ($c['semaines'] ?? []) as $w) {
    if ((int) ($w['semaine'] ?? 0) === $week) {
        $thisWeek = $w;
    }
}
// Anneau de progression : part des semaines cochées
$circ = 2 * M_PI * 52;
$done = $p->getProgression();

// Macros : part des calories (protéines et glucides 4 kcal/g, lipides 9 kcal/g)
$macros = [];
if ($showKcal) {
    $kp = (int) $est['proteines_g'] * 4; $kg = (int) $est['glucides_g'] * 4; $kl = (int) $est['lipides_g'] * 9;
    $total = max(1, $kp + $kg + $kl);
    $macros = [
        'p' => [$est['proteines_g'], $kp / $total, '#2F8F5B'],
        'g' => [$est['glucides_g'], $kg / $total, '#1E3A5F'],
        'l' => [$est['lipides_g'], $kl / $total, '#D4A017'],
    ];
}
// Sport : séances prévues dans la semaine et durée d'une séance
$sportDays = array_values(array_filter((array) ($c['sport']['jours'] ?? []), fn($d) => empty($d['repos'])));
$sessionMin = $sportDays ? max(array_map(fn($d) => (int) ($d['duree_min'] ?? 0), $sportDays)) : 0;
$tobacco = !empty($c['tabac']['concerne']);

// Repas : type de moment d'après son libellé (FR, EN ou AR), pour l'icône et la couleur
$momentKind = function (string $label): string {
    $l = mb_strtolower($label);
    $kinds = ['matin' => ['petit', 'breakfast', 'فطور'], 'collation' => ['collation', 'snack', 'goûter', 'خفيفة', 'لمجة'],
              'midi' => ['déjeuner', 'dejeuner', 'lunch', 'غداء'], 'soir' => ['dîner', 'diner', 'dinner', 'عشاء']];
    foreach ($kinds as $kind => $words) {
        foreach ($words as $word) {
            if (str_contains($l, $word)) {
                return $kind;
            }
        }
    }
    return 'repas';
};
$momentIcon = ['matin' => 'icofont-coffee-cup', 'midi' => 'icofont-sun-alt', 'collation' => 'icofont-fruits', 'soir' => 'icofont-moon', 'repas' => 'icofont-dining-table'];

$precautions = $list($c['precautions'] ?? []);
$recos = $list($c['habitudes'] ?? []);
?>
<!-- 1. Barre d'outils -->
<div class="lt-prog-toolbar mb-3">
    <?php if (count($programmes) > 1): ?>
        <nav class="lt-prog-switch" aria-label="<?= e($t['etsi_p_history']) ?>">
            <span><?= $t['etsi_p_history'] ?> :</span>
            <?php foreach ($programmes as $other): ?>
                <a href="index.php?page=etsi_programme&amp;id=<?= $other->getId() ?>" class="<?= $other->getId() === $p->getId() ? 'active' : '' ?>"<?= $other->getId() === $p->getId() ? ' aria-current="page"' : '' ?>>
                    <?= e(substr($other->getCreatedAt(), 0, 10)) ?> · <?= $opt('objectif', $other->getObjectif()) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php else: ?>
        <span class="lt-note"><?= sprintf($t['etsi_p_meta'], e(substr($p->getCreatedAt(), 0, 10)), $p->getDureeSemaines()) ?></span>
    <?php endif; ?>
    <div class="d-flex flex-wrap align-items-center lt-gap">
        <a class="btn btn-sm btn-main btn-round-full" href="index.php?page=etsi_programme_form"><i class="icofont-plus mr-1" aria-hidden="true"></i><?= $t['etsi_f_new'] ?></a>
        <a class="btn btn-sm btn-outline-primary btn-round-full" href="index.php?page=etsi_programme_print&amp;id=<?= $p->getId() ?>"><i class="icofont-print mr-1"></i><?= $t['etsi_p_print'] ?></a>
        <form method="POST" action="index.php?page=etsi_programme_delete" class="lt-inline-form" data-confirm="<?= e($t['etsi_p_confirm_delete']) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="id" value="<?= $p->getId() ?>">
            <button type="submit" class="btn btn-sm btn-link text-danger"><i class="icofont-ui-delete mr-1"></i><?= $t['btn_delete'] ?></button>
        </form>
    </div>
</div>

<?php if (($c['mode'] ?? '') === 'regles'): ?>
    <p class="lt-prog-notice mb-3"><i class="icofont-info-circle" aria-hidden="true"></i><span><?= $t['etsi_p_rules_notice'] ?></span></p>
<?php endif; ?>

<!-- 2. Résumé : objectif, étape de la semaine, progression -->
<div class="lt-prog-hero mb-3">
    <div class="flex-grow-1">
        <span class="lt-prog-goal"><?= $opt('objectif', $est['objectif_effectif'] ?? $p->getObjectif()) ?> · <?= sprintf($t['etsi_p_weeks'], $p->getDureeSemaines()) ?></span>
        <p class="lt-prog-resume"><?= e((string) ($c['resume'] ?? '')) ?></p>
        <?php if ($ended): ?>
            <div class="lt-prog-now">
                <small><i class="icofont-check-circled mr-1" aria-hidden="true"></i><?= sprintf($t['etsi_v_ended'], date('d/m/Y', strtotime((string) $p->getDateFin()))) ?></small>
                <strong><?= sprintf($t['etsi_v_ended_weeks'], count($p->getSemainesFaites()), $p->getDureeSemaines()) ?></strong>
                <a class="lt-link small" href="#semaines"><?= $t['etsi_v_all_steps'] ?> <i class="icofont-simple-right" aria-hidden="true"></i></a>
            </div>
        <?php elseif ($thisWeek): ?>
            <div class="lt-prog-now">
                <small><i class="icofont-flag mr-1" aria-hidden="true"></i><?= $t['etsi_v_now'] ?> · <?= sprintf($t['etsi_week_of'], $week, $p->getDureeSemaines()) ?><?= trim((string) ($thisWeek['focus'] ?? '')) !== '' ? ' · ' . e((string) $thisWeek['focus']) : '' ?></small>
                <strong><?= e((string) ($thisWeek['objectif'] ?? '')) ?></strong>
                <a class="lt-link small" href="#semaines"><?= $t['etsi_v_all_steps'] ?> <i class="icofont-simple-right" aria-hidden="true"></i></a>
            </div>
        <?php endif; ?>
    </div>
    <div class="lt-ring" data-animate>
        <svg viewBox="0 0 120 120" role="img" aria-label="<?= e(sprintf($t['etsi_v_ring'], $done, count($p->getSemainesFaites()), $p->getDureeSemaines())) ?>">
            <circle cx="60" cy="60" r="52" class="lt-ring-track"/>
            <?php if ($done > 0): ?>
                <circle cx="60" cy="60" r="52" class="lt-ring-value" transform="rotate(-90 60 60)"
                        data-dash="<?= round($circ * $done / 100, 2) ?>" data-circ="<?= round($circ, 2) ?>"
                        stroke-dasharray="<?= round($circ * $done / 100, 2) ?> <?= round($circ, 2) ?>"/>
            <?php endif; ?>
            <text x="60" y="62" text-anchor="middle" class="lt-ring-big"><tspan data-count="<?= $done ?>" data-plain><?= $done ?></tspan>%</text>
            <text x="60" y="80" text-anchor="middle" class="lt-ring-small"><?= sprintf($t['etsi_v_ring_sub'], count($p->getSemainesFaites()), $p->getDureeSemaines()) ?></text>
        </svg>
        <small><?= $t['etsi_p_progress'] ?></small>
    </div>
</div>

<?php if ($precautions || in_array('objectif_ajuste', $flags, true)): ?>
    <div class="lt-prog-care mb-3" role="note">
        <h5><i class="icofont-doctor mr-1" aria-hidden="true"></i><?= $t['etsi_p_precautions'] ?></h5>
        <ul class="mb-0">
            <?php if (in_array('objectif_ajuste', $flags, true)): ?><li><?= $t['etsi_p_goal_adjusted'] ?></li><?php endif; ?>
            <?php foreach ($precautions as $item): ?><li><?= e($item) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php if (!empty($c['verifications'])): ?>
    <div class="alert alert-warning"><i class="icofont-warning-alt mr-1"></i><?= $t['etsi_p_verify'] ?></div>
<?php endif; ?>

<!-- 3. Chiffres clés (animés de zéro à leur valeur quand ils apparaissent : assets/front/js/etsi-programme.js) -->
<div class="row lt-stats" data-animate data-stagger="150">
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-energy h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_kcal'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-fire-burn"></i></span></div>
            <?php if ($showKcal): ?>
                <p class="lt-stat-value"><span data-count="<?= (int) $est['kcal'] ?>"><?= $int($est['kcal']) ?></span> <small><?= $t['etsi_v_kcal_unit'] ?></small></p>
                <p class="lt-stat-sub"><?= sprintf($t['etsi_v_tdee'], $int($est['tdee'] ?? 0)) ?></p>
                <div class="lt-stat-bar is-stacked" aria-hidden="true">
                    <?php foreach ($macros as [$g, $share, $color]): ?><span style="width: <?= round($share * 100, 1) ?>%; background: <?= $color ?>"></span><?php endforeach; ?>
                </div>
                <p class="lt-stat-legend"><?php foreach ($macros as $k => [$g, $share, $color]): ?><span style="--c: <?= $color ?>"><?= $t['etsi_p_macro_' . $k] ?> <span data-count="<?= (int) $g ?>"><?= (int) $g ?></span> g</span><?php endforeach; ?></p>
            <?php else: ?>
                <p class="lt-stat-text"><?= $t['etsi_v_balanced'] ?></p>
                <p class="lt-stat-sub"><?= $t['etsi_v_balanced_sub'] ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-water h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_water'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-glass"></i></span></div>
            <?php if (!empty($est['eau_restriction'])): ?>
                <p class="lt-stat-text"><?= $t['etsi_v_water_medical'] ?></p>
                <p class="lt-stat-sub"><?= $t['etsi_v_water_medical_sub'] ?></p>
            <?php else: $waterPct = $ratio($est['eau_actuelle_ml'] ?? 0, $est['eau_ml'] ?? 0); ?>
                <p class="lt-stat-value"><span data-count="<?= round(($est['eau_ml'] ?? 0) / 1000, 1) ?>" data-dec="1"><?= $num(($est['eau_ml'] ?? 0) / 1000) ?></span> <small><?= $t['etsi_v_l_day'] ?></small></p>
                <p class="lt-stat-sub"><?= sprintf($t['etsi_v_now_l'], $num(($est['eau_actuelle_ml'] ?? 0) / 1000)) ?></p>
                <div class="lt-stat-bar" role="progressbar" aria-valuenow="<?= $waterPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_v_water']) ?>">
                    <span style="width: <?= $waterPct ?>%"></span>
                </div>
                <p class="lt-stat-legend"><span><?= sprintf($t['etsi_v_of_target'], '<span data-count="' . $waterPct . '">' . $waterPct . '</span>') ?></span></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-sleep h-100">
            <?php $sleepPct = $ratio($est['sommeil_actuel_h'] ?? 0, $est['sommeil_cible_h'] ?? 8); ?>
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_sleep'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-bed"></i></span></div>
            <p class="lt-stat-value"><span data-count="<?= round((float) ($est['sommeil_cible_h'] ?? 8), 1) ?>" data-dec="1"><?= $num($est['sommeil_cible_h'] ?? 8) ?></span> <small><?= $t['etsi_v_h_night'] ?></small></p>
            <p class="lt-stat-sub"><?= sprintf($t['etsi_v_bedtime'], e((string) ($est['coucher_conseille'] ?? ''))) ?></p>
            <div class="lt-stat-bar" role="progressbar" aria-valuenow="<?= $sleepPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_v_sleep']) ?>">
                <span style="width: <?= $sleepPct ?>%"></span>
            </div>
            <p class="lt-stat-legend"><?= sprintf($t['etsi_v_now_h'], $num($est['sommeil_actuel_h'] ?? 0)) ?></p>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-sport h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_sport'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-gym-alt-3"></i></span></div>
            <p class="lt-stat-value"><span data-count="<?= count($sportDays) ?>"><?= count($sportDays) ?></span> <small><?= $t['etsi_v_per_week'] ?></small></p>
            <p class="lt-stat-sub"><?= $sportDays ? sprintf($t['etsi_v_session_min'], $sessionMin) : $t['etsi_v_walk'] ?></p>
            <p class="lt-stat-legend"><?= $t['etsi_ql_niveau'] ?> : <?= $opt('niveau', $prof['niveau'] ?? '') ?></p>
        </div>
    </div>
</div>

<!-- 4. Détails du programme, par thème -->
<section class="lt-prog-section mb-4" aria-labelledby="detailsTitle">
    <h3 id="detailsTitle" class="sr-only"><?= $t['etsi_v_tabs'] ?></h3>
    <div class="lt-tabs" data-tabs data-tabs-first>
        <div class="lt-tab-list lt-seg" role="tablist" aria-label="<?= e($t['etsi_v_tabs']) ?>">
            <button type="button" role="tab" class="lt-seg-btn" id="sec-tab-food" aria-controls="sec-food" data-tab="sec-food"><i class="icofont-food-basket" aria-hidden="true"></i><span><?= $t['etsi_v_tab_food'] ?></span></button>
            <button type="button" role="tab" class="lt-seg-btn" id="sec-tab-sport" aria-controls="sec-sport" data-tab="sec-sport"><i class="icofont-gym-alt-3" aria-hidden="true"></i><span><?= $t['etsi_v_tab_sport'] ?></span></button>
            <button type="button" role="tab" class="lt-seg-btn" id="sec-tab-water" aria-controls="sec-water" data-tab="sec-water"><i class="icofont-water-drop" aria-hidden="true"></i><span><?= $t['etsi_v_tab_water'] ?></span></button>
            <button type="button" role="tab" class="lt-seg-btn" id="sec-tab-sleep" aria-controls="sec-sleep" data-tab="sec-sleep"><i class="icofont-moon" aria-hidden="true"></i><span><?= $tobacco ? $t['etsi_v_tab_sleep_tob'] : $t['etsi_v_tab_sleep'] ?></span></button>
        </div>

        <!-- Alimentation -->
        <div class="lt-tab-panel" id="sec-food" role="tabpanel" aria-labelledby="sec-tab-food">
            <h4 class="lt-tab-title"><?= $t['etsi_v_tab_food'] ?></h4>
            <div class="row">
                <div class="col-lg-8 mb-3">
                    <div class="lt-tabs" data-tabs>
                        <div class="lt-tab-list" role="tablist" aria-label="<?= e($t['etsi_p_meals']) ?>">
                            <?php foreach ((array) ($c['nutrition']['jours'] ?? []) as $i => $day): ?>
                                <button type="button" role="tab" class="lt-tab" id="meal-tab-<?= $i ?>" aria-controls="meal-<?= $i ?>" data-tab="meal-<?= $i ?>"><?= e((string) ($day['jour'] ?? '')) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <?php foreach ((array) ($c['nutrition']['jours'] ?? []) as $i => $day):
                            $dayKcal = array_sum(array_map(fn($m) => (int) ($m['kcal'] ?? 0), (array) ($day['repas'] ?? []))); ?>
                            <div class="lt-tab-panel" id="meal-<?= $i ?>" role="tabpanel" aria-labelledby="meal-tab-<?= $i ?>">
                                <h5 class="lt-tab-title"><?= e((string) ($day['jour'] ?? '')) ?></h5>
                                <?php if ($showKcal && $dayKcal > 0): ?>
                                    <div class="lt-day-total">
                                        <span><?= $t['etsi_v_day_total'] ?></span>
                                        <strong><?= $int($dayKcal) ?> kcal</strong>
                                        <span class="lt-day-total-pct"><?= sprintf($t['etsi_v_of_target'], $ratio($dayKcal, (int) $est['kcal'])) ?></span>
                                    </div>
                                <?php endif; ?>
                                <ul class="lt-meals">
                                    <?php foreach ((array) ($day['repas'] ?? []) as $meal): $kind = $momentKind((string) ($meal['moment'] ?? '')); ?>
                                        <li class="lt-meal-row is-<?= $kind ?>">
                                            <span class="lt-meal-icon" aria-hidden="true"><i class="<?= $momentIcon[$kind] ?>"></i></span>
                                            <div class="lt-meal-body">
                                                <div class="lt-meal-top">
                                                    <span class="lt-meal-moment"><?= e((string) ($meal['moment'] ?? '')) ?></span>
                                                    <?php if ($showKcal && (int) ($meal['kcal'] ?? 0) > 0): ?><span class="lt-meal-kcal"><?= (int) $meal['kcal'] ?> kcal</span><?php endif; ?>
                                                </div>
                                                <strong class="lt-meal-dish"><?= e((string) ($meal['plat'] ?? '')) ?></strong>
                                                <?php if (trim((string) ($meal['portions'] ?? '')) !== '' || trim((string) ($meal['alternative'] ?? '')) !== ''): ?>
                                                    <details class="lt-more">
                                                        <summary><?= $t['etsi_v_details'] ?></summary>
                                                        <?php if (trim((string) ($meal['portions'] ?? '')) !== ''): ?><p class="mb-1"><?= e((string) $meal['portions']) ?></p><?php endif; ?>
                                                        <?php if ($showKcal && (int) ($meal['proteines_g'] ?? 0) > 0): ?><p class="mb-1 text-muted"><?= sprintf($t['etsi_v_protein'], (int) $meal['proteines_g']) ?></p><?php endif; ?>
                                                        <?php if (trim((string) ($meal['alternative'] ?? '')) !== ''): ?><p class="mb-0 text-muted"><i class="icofont-exchange mr-1" aria-hidden="true"></i><?= e((string) $meal['alternative']) ?></p><?php endif; ?>
                                                    </details>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-lg-4 mb-3">
                    <div class="lt-side-card mb-3">
                        <h5><?= $t['etsi_p_energy'] ?></h5>
                        <?php if ($macros): ?>
                            <div data-animate>
                                <div class="lt-donut-wrap">
                                    <svg viewBox="0 0 140 140" class="lt-donut" role="img" aria-label="<?= e(sprintf($t['etsi_p_macros_aria'], $est['proteines_g'], $est['glucides_g'], $est['lipides_g'])) ?>">
                                        <?php $offset = 0; $ring = 2 * M_PI * 54; foreach ($macros as [$g, $share, $color]): $len = $share * $ring; ?>
                                            <circle cx="70" cy="70" r="54" fill="none" stroke="<?= $color ?>" stroke-width="16"
                                                    data-dash="<?= round($len, 2) ?>" data-circ="<?= round($ring, 2) ?>" data-offset="<?= round($offset, 2) ?>"
                                                    stroke-dasharray="<?= round($len, 2) ?> <?= round($ring - $len, 2) ?>" stroke-dashoffset="<?= round(-$offset, 2) ?>" transform="rotate(-90 70 70)"/>
                                        <?php $offset += $len; endforeach; ?>
                                        <text x="70" y="66" text-anchor="middle" class="lt-donut-big"><tspan data-count="<?= (int) $est['kcal'] ?>" data-plain><?= (int) $est['kcal'] ?></tspan></text>
                                        <text x="70" y="86" text-anchor="middle" class="lt-donut-small">kcal / <?= $t['etsi_p_day'] ?></text>
                                    </svg>
                                </div>
                                <ul class="list-unstyled lt-macro-legend">
                                    <?php foreach ($macros as $k => [$g, $share, $color]): ?>
                                        <li><span style="--c: <?= $color ?>"></span><?= $t['etsi_p_macro_' . $k] ?><strong><span data-count="<?= (int) $g ?>"><?= (int) $g ?></span> g · <span data-count="<?= (int) round($share * 100) ?>"><?= (int) round($share * 100) ?></span>%</strong></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php else: ?>
                            <p class="lt-note mb-0"><?= $t['etsi_p_no_calories'] ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($list($c['nutrition']['collations'] ?? [])): ?>
                        <div class="lt-side-card mb-3">
                            <h5><?= $t['etsi_p_snacks'] ?></h5>
                            <ul class="lt-prog-tips mb-0"><?php foreach ($list($c['nutrition']['collations']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                    <?php if ($list($c['nutrition']['principes'] ?? [])): ?>
                        <details class="lt-side-card lt-more-card">
                            <summary><?= $t['etsi_v_principles'] ?></summary>
                            <ul class="lt-prog-tips mb-0 mt-2"><?php foreach ($list($c['nutrition']['principes']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sport -->
        <div class="lt-tab-panel" id="sec-sport" role="tabpanel" aria-labelledby="sec-tab-sport">
            <h4 class="lt-tab-title"><?= $t['etsi_v_tab_sport'] ?></h4>
            <?php if ($list($c['sport']['principes'] ?? [])): ?>
                <ul class="lt-prog-tips"><?php foreach ($list($c['sport']['principes']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <div class="lt-tabs" data-tabs>
                <div class="lt-tab-list" role="tablist" aria-label="<?= e($t['etsi_p_sport']) ?>">
                    <?php foreach ((array) ($c['sport']['jours'] ?? []) as $i => $day): ?>
                        <button type="button" role="tab" class="lt-tab <?= !empty($day['repos']) ? 'is-rest' : '' ?>" id="sport-tab-<?= $i ?>" aria-controls="sport-<?= $i ?>" data-tab="sport-<?= $i ?>"><?= e((string) ($day['jour'] ?? '')) ?></button>
                    <?php endforeach; ?>
                </div>
                <?php foreach ((array) ($c['sport']['jours'] ?? []) as $i => $day): ?>
                    <div class="lt-tab-panel" id="sport-<?= $i ?>" role="tabpanel" aria-labelledby="sport-tab-<?= $i ?>">
                        <h5 class="lt-tab-title"><?= e((string) ($day['jour'] ?? '')) ?></h5>
                        <div class="lt-session">
                            <div class="d-flex flex-wrap justify-content-between align-items-center lt-gap mb-2">
                                <strong class="lt-session-title"><?= e((string) ($day['titre'] ?? '')) ?></strong>
                                <span class="lt-progress-pill"><?= !empty($day['repos']) ? $t['etsi_p_rest'] : sprintf($t['etsi_p_minutes'], (int) ($day['duree_min'] ?? 0)) ?></span>
                            </div>
                            <?php if (trim((string) ($day['echauffement'] ?? '')) !== ''): ?>
                                <p class="lt-session-step"><i class="icofont-runner-alt-1" aria-hidden="true"></i><span><strong><?= $t['etsi_p_warmup'] ?> :</strong> <?= e((string) $day['echauffement']) ?></span></p>
                            <?php endif; ?>
                            <?php if (!empty($day['exercices'])): ?>
                                <ol class="lt-ex-list">
                                    <?php foreach (array_values((array) $day['exercices']) as $n => $ex): ?>
                                        <li>
                                            <span class="lt-ex-num" aria-hidden="true"><?= $n + 1 ?></span>
                                            <div class="lt-ex-name">
                                                <strong><?= e((string) ($ex['nom'] ?? '')) ?></strong>
                                                <?php if (trim((string) ($ex['consigne'] ?? '')) !== ''): ?><small><?= e((string) $ex['consigne']) ?></small><?php endif; ?>
                                            </div>
                                            <div class="lt-ex-meta">
                                                <strong title="<?= e($t['etsi_p_sets'] . ' × ' . $t['etsi_p_reps']) ?>"><?= (int) ($ex['series'] ?? 0) ?> × <?= e((string) ($ex['repetitions'] ?? '')) ?></strong>
                                                <?php if ((int) ($ex['repos_s'] ?? 0) > 0): ?><small><?= sprintf($t['etsi_v_rest_short'], (int) $ex['repos_s']) ?></small><?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                            <?php if (trim((string) ($day['retour_calme'] ?? '')) !== ''): ?>
                                <p class="lt-session-step mb-0"><i class="icofont-heart-beat-alt" aria-hidden="true"></i><span><strong><?= $t['etsi_p_cooldown'] ?> :</strong> <?= e((string) $day['retour_calme']) ?></span></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($list($c['sport']['progression'] ?? [])): ?>
                <details class="lt-more mt-3">
                    <summary><?= $t['etsi_p_progression'] ?></summary>
                    <ul class="lt-prog-tips mb-0 mt-2"><?php foreach ($list($c['sport']['progression']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                </details>
            <?php endif; ?>
        </div>

        <!-- Hydratation -->
        <div class="lt-tab-panel" id="sec-water" role="tabpanel" aria-labelledby="sec-tab-water">
            <h4 class="lt-tab-title"><?= $t['etsi_v_tab_water'] ?></h4>
            <div class="row">
                <div class="col-lg-7 mb-3">
                    <?php if (!empty($est['eau_restriction'])): ?>
                        <p class="lt-note mb-0"><?= $t['etsi_p_water_medical'] ?></p>
                    <?php else: ?>
                        <p class="lt-prog-big"><?= $num(($est['eau_ml'] ?? 0) / 1000) ?> L<small> / <?= $t['etsi_p_day'] ?></small></p>
                        <p class="small mb-3"><?= sprintf($t['etsi_p_water_now'], $num(($est['eau_actuelle_ml'] ?? 0) / 1000)) ?>
                            <?php if (!empty($est['eau_sport_ml'])): ?> <?= sprintf($t['etsi_p_water_sport'], (int) $est['eau_sport_ml']) ?><?php endif; ?></p>
                        <h5 class="lt-sub-title"><?= $t['etsi_v_schedule'] ?></h5>
                        <ol class="lt-water-times" data-water-times="<?= e(json_encode(array_column((array) $est['hydratation'], 'heure'))) ?>">
                            <?php foreach ((array) $est['hydratation'] as $h): ?>
                                <li><span><?= e($h['heure']) ?></span><strong><?= (int) $h['ml'] ?> ml</strong></li>
                            <?php endforeach; ?>
                        </ol>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-round-full mt-3 d-none" data-water-reminders
                                data-text="<?= e($t['etsi_p_water_notification']) ?>" data-on="<?= e($t['etsi_p_reminders_on']) ?>" data-denied="<?= e($t['etsi_p_reminders_denied']) ?>">
                            <i class="icofont-alarm mr-1"></i><?= $t['etsi_p_reminders'] ?>
                        </button>
                        <small class="d-block text-muted mt-1" data-water-status></small>
                    <?php endif; ?>
                </div>
                <?php if ($list($c['hydratation']['conseils'] ?? [])): ?>
                    <div class="col-lg-5 mb-3">
                        <div class="lt-side-card">
                            <h5><?= $t['etsi_v_water_tips'] ?></h5>
                            <ul class="lt-prog-tips mb-0"><?php foreach ($list($c['hydratation']['conseils']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Sommeil (et tabac) -->
        <div class="lt-tab-panel" id="sec-sleep" role="tabpanel" aria-labelledby="sec-tab-sleep">
            <h4 class="lt-tab-title"><?= $tobacco ? $t['etsi_v_tab_sleep_tob'] : $t['etsi_v_tab_sleep'] ?></h4>
            <div class="row">
                <div class="col-lg-<?= $tobacco ? '4' : '5' ?> mb-3">
                    <div class="lt-side-card h-100">
                        <h5><?= $t['etsi_p_sleep'] ?></h5>
                        <p class="lt-prog-big"><?= $num($est['sommeil_cible_h'] ?? 8) ?> h<small> / <?= $t['etsi_p_night'] ?></small></p>
                        <ul class="list-unstyled lt-prog-kv">
                            <li><span><?= $t['etsi_p_sleep_now'] ?></span><strong><?= $num($est['sommeil_actuel_h'] ?? 0) ?> h</strong></li>
                            <li><span><?= $t['etsi_p_sleep_reco'] ?></span><strong><?= (int) ($est['sommeil_min_h'] ?? 7) ?>–<?= (int) ($est['sommeil_max_h'] ?? 9) ?> h</strong></li>
                            <li><span><?= $t['etsi_p_bedtime'] ?></span><strong><?= e((string) ($est['coucher_conseille'] ?? '')) ?></strong></li>
                            <li><span><?= $t['etsi_ql_lever'] ?></span><strong><?= e((string) ($est['lever'] ?? '')) ?></strong></li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-<?= $tobacco ? '4' : '7' ?> mb-3">
                    <h5 class="lt-sub-title"><?= $t['etsi_p_routine'] ?></h5>
                    <ol class="lt-timeline"><?php foreach ($list($c['sommeil']['routine'] ?? []) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ol>
                    <?php if ($list($c['sommeil']['conseils'] ?? [])): ?>
                        <details class="lt-more mt-2">
                            <summary><?= $t['etsi_v_sleep_tips'] ?></summary>
                            <ul class="lt-prog-tips mb-0 mt-2"><?php foreach ($list($c['sommeil']['conseils']) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                        </details>
                    <?php endif; ?>
                </div>
                <?php if ($tobacco): ?>
                    <div class="col-lg-4 mb-3">
                        <div class="lt-side-card h-100">
                            <h5><i class="icofont-no-smoking mr-1" aria-hidden="true"></i><?= $t['etsi_p_tobacco'] ?></h5>
                            <ul class="lt-prog-tips"><?php foreach ($list($c['tabac']['strategies'] ?? []) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                            <?php if (trim((string) ($c['tabac']['orientation'] ?? '')) !== ''): ?>
                                <p class="lt-note mb-0"><i class="icofont-doctor mr-1"></i><?= e((string) $c['tabac']['orientation']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- 5. Recommandations -->
<?php if ($recos): ?>
    <section class="lt-prog-section mb-4" aria-labelledby="recoTitle">
        <h3 id="recoTitle" class="lt-section-title"><i class="icofont-light-bulb" aria-hidden="true"></i><?= $t['etsi_v_reco'] ?></h3>
        <ul class="lt-reco-list">
            <?php foreach (array_slice($recos, 0, 3) as $item): ?><li><i class="icofont-check-circled" aria-hidden="true"></i><span><?= e($item) ?></span></li><?php endforeach; ?>
        </ul>
        <?php if (count($recos) > 3): ?>
            <details class="lt-more mt-2">
                <summary><?= sprintf($t['etsi_v_reco_more'], count($recos)) ?></summary>
                <ul class="lt-reco-list mt-2 mb-0">
                    <?php foreach (array_slice($recos, 3) as $item): ?><li><i class="icofont-check-circled" aria-hidden="true"></i><span><?= e($item) ?></span></li><?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </section>
<?php endif; ?>

<!-- 6. Détails repliables -->
<div class="row">
    <?php if ($list($c['explications'] ?? []) || $showKcal): ?>
        <div class="col-md-6 mb-4">
            <details class="lt-prog-why">
                <summary><i class="icofont-question-circle mr-1" aria-hidden="true"></i><?= $t['etsi_p_why'] ?></summary>
                <ul class="mb-0"><?php foreach ($list($c['explications'] ?? []) as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
                <?php if ($showKcal): ?><p class="lt-note mt-2 mb-0"><?= sprintf($t['etsi_p_energy_note'], (int) $est['bmr'], (int) $est['tdee']) ?></p><?php endif; ?>
            </details>
        </div>
    <?php endif; ?>
    <div class="col-md-6 mb-4">
        <details class="lt-prog-why">
            <summary><i class="icofont-user-alt-3 mr-1" aria-hidden="true"></i><?= $t['etsi_v_profile'] ?></summary>
            <ul class="list-unstyled lt-prog-kv mt-2">
                <li><span><?= $t['etsi_ql_age'] ?></span><strong><?= e((string) ($prof['age'] ?? '')) ?> <?= $t['etsi_qu_age'] ?></strong></li>
                <li><span><?= $t['etsi_ql_poids'] ?></span><strong><?= $num($prof['poids'] ?? 0) ?> kg</strong></li>
                <li><span><?= $t['etsi_ql_taille'] ?></span><strong><?= e((string) ($prof['taille'] ?? '')) ?> cm</strong></li>
                <li><span><?= $t['etsi_imc'] ?></span><strong><?= $num($est['imc'] ?? 0) ?></strong></li>
                <li><span><?= $t['etsi_ql_niveau'] ?></span><strong><?= $opt('niveau', $prof['niveau'] ?? '') ?></strong></li>
                <li><span><?= $t['etsi_ql_regime'] ?></span><strong><?= $opt('regime', $prof['regime'] ?? '') ?></strong></li>
            </ul>
        </details>
    </div>
</div>

<p class="lt-disclaimer"><i class="icofont-doctor mr-1"></i><?= $t['etsi_coach_disclaimer'] ?></p>
<p class="lt-note small mb-0"><?= ($c['mode'] ?? '') === 'regles' ? sprintf($t['etsi_p_generated_rules'], e(substr($p->getCreatedAt(), 0, 16))) : sprintf($t['etsi_p_generated'], e(substr($p->getCreatedAt(), 0, 16)), e($p->getModele())) ?></p>
