<?php
/**
 * views/front/etsi/etsi_suivi.php
 * Partie 2 de la page « Mon programme » (views/front/etsi/etsi_programme_page.php) : « Mon suivi ».
 *  1. cartes de bilan calculées à partir des journées suivies : poids (et évolution depuis le
 *     début), eau et sommeil moyens par rapport aux objectifs, journées remplies ;
 *  2. la case du jour : seule la journée d'aujourd'hui se remplit (la date n'est pas choisie),
 *     une fois, corrigeable jusqu'à minuit, et seulement pendant la période du défi ;
 *  3. le calendrier du défi (une case par jour : remplie, non remplie, aujourd'hui, à venir)
 *     et la courbe du poids ;
 *  4. étapes semaine par semaine (à cocher) ;
 *  5. historique : seule la journée d'aujourd'hui peut être corrigée ou supprimée.
 * Variables (de etsi_programme_page.php) : $programme (ProgrammeModel), $suivis (SuiviModel[], du plus ancien
 * au plus récent), $period (ProgrammeController::trackingPeriod), $editing (journée d'aujourd'hui ou null),
 * $old, $errors, $num, $int, $opt
 */
$p = $programme;
$c = $p->getContenu();
$est = $p->getEstimations();
$ended = $p->isTermine();                                  // programme terminé : journal en lecture seule
$week = $ended ? 0 : $p->getSemaineCourante();              // et aucune semaine « en cours »
$goal = $est['objectif_effectif'] ?? $p->getObjectif();
$ratio = fn($now, $target): int => $target > 0 ? (int) max(0, min(100, round($now * 100 / $target))) : 0;
$avg = fn(array $values): ?float => $values ? array_sum($values) / count($values) : null;
$fmt = fn(string $ymd): string => date('d/m/Y', strtotime($ymd));
$dayName = fn(string $ymd): string => $t['etsi_r_day_' . ((int) date('N', strtotime($ymd)) - 1)] ?? '';

// Bilan du suivi
$weights = array_values(array_filter($suivis, fn(SuiviModel $s) => $s->getPoids() !== null));
$lastWeight = $weights ? end($weights)->getPoids() : null;
$delta = count($weights) >= 2 ? round($lastWeight - $weights[0]->getPoids(), 1) : null;
// Couleur de l'évolution : verte si elle va dans le sens de l'objectif
$tone = 'is-neutral';
if ($delta !== null && $delta != 0) {
    if ($goal === 'perte') {
        $tone = $delta < 0 ? 'is-good' : 'is-bad';
    } elseif ($goal === 'muscle') {
        $tone = $delta > 0 ? 'is-good' : 'is-bad';
    } elseif (abs($delta) <= 1) {
        $tone = 'is-good';
    }
}
$avgWater = $avg(array_values(array_filter(array_map(fn(SuiviModel $s) => $s->getEau(), $suivis), fn($v) => $v !== null)));
$avgSleep = $avg(array_values(array_filter(array_map(fn(SuiviModel $s) => $s->getSommeil(), $suivis), fn($v) => $v !== null)));
$waterTarget = empty($est['eau_restriction']) ? ($est['eau_ml'] ?? 0) / 1000 : 0;
$sleepTarget = (float) ($est['sommeil_cible_h'] ?? 8);
$sessions = array_sum(array_map(fn(SuiviModel $s) => (int) $s->getSeances(), $suivis));

// Calendrier du défi : une case par jour, de la date de début à la fin des semaines choisies
$filled = array_flip(array_map(fn(SuiviModel $s) => $s->getDate(), $suivis));
$calendar = [];
$start = new DateTimeImmutable($period['start']);
for ($i = 0; $i < $period['days']; $i++) {
    $date = $start->modify("+$i days")->format('Y-m-d');
    $status = isset($filled[$date]) ? 'done' : ($date < $period['today'] ? 'missed' : ($date === $period['today'] ? 'today' : 'future'));
    $calendar[intdiv($i, 7)][] = ['date' => $date, 'n' => $i + 1, 'status' => $status, 'now' => $date === $period['today']];
}
$filledInPeriod = count(array_filter(array_merge(...$calendar), fn($d) => $d['status'] === 'done'));
$weekIndex = $period['ended'] ? count($calendar) - 1 : max(0, intdiv($period['day'] - 1, 7));
$statusIcon = ['done' => 'icofont-check', 'missed' => 'icofont-minus', 'today' => 'icofont-ui-edit', 'future' => 'icofont-lock'];
$statusLabel = ['done' => $t['etsi_v_cal_done'], 'missed' => $t['etsi_v_cal_missed'], 'today' => $t['etsi_v_cal_today'], 'future' => $t['etsi_v_cal_future']];
$tomorrow = (new DateTimeImmutable($period['today']))->modify('+1 day')->format('Y-m-d');

// Courbe du poids
$chart = null;
if (count($weights) >= 2) {
    $vals = array_map(fn(SuiviModel $s) => $s->getPoids(), $weights);
    $lo = floor(min($vals) - 1); $hi = ceil(max($vals) + 1);
    $W = 560; $H = 180; $pl = 40; $pr = 12; $pt = 12; $pb = 28;
    $pts = [];
    foreach ($weights as $i => $s) {
        $x = $pl + $i * ($W - $pl - $pr) / max(1, count($weights) - 1);
        $y = $pt + ($hi - $s->getPoids()) * ($H - $pt - $pb) / max(1, $hi - $lo);
        $pts[] = [round($x, 1), round($y, 1), $s];
    }
    $chart = compact('W', 'H', 'pl', 'pr', 'pt', 'pb', 'lo', 'hi', 'pts');
}
?>
<!-- 1. Bilan -->
<div class="row lt-stats">
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-weight h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_weight'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-heartbeat"></i></span></div>
            <?php if ($lastWeight !== null): ?>
                <p class="lt-stat-value"><?= $num($lastWeight) ?> <small>kg</small></p>
                <?php if ($delta !== null): ?>
                    <p class="lt-stat-trend <?= $tone ?>">
                        <i class="icofont-caret-<?= $delta < 0 ? 'down' : 'up' ?>" aria-hidden="true"></i><?= sprintf($t['etsi_v_weight_since'], ($delta > 0 ? '+' : '') . $num($delta)) ?>
                    </p>
                <?php else: ?>
                    <p class="lt-stat-sub"><?= sprintf($t['etsi_v_weight_first'], e($fmt($weights[0]->getDate()))) ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p class="lt-stat-text">—</p>
                <p class="lt-stat-sub"><?= $t['etsi_v_no_data'] ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-water h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_avg_water'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-glass"></i></span></div>
            <?php if ($avgWater !== null): ?>
                <p class="lt-stat-value"><?= $num($avgWater) ?> <small><?= $t['etsi_v_l_day'] ?></small></p>
                <?php if ($waterTarget > 0): $wp = $ratio($avgWater, $waterTarget); ?>
                    <div class="lt-stat-bar" role="progressbar" aria-valuenow="<?= $wp ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_v_avg_water']) ?>"><span style="width: <?= $wp ?>%"></span></div>
                    <p class="lt-stat-legend"><?= sprintf($t['etsi_v_of_goal'], $wp, $num($waterTarget) . ' L') ?></p>
                <?php endif; ?>
            <?php else: ?>
                <p class="lt-stat-text">—</p>
                <p class="lt-stat-sub"><?= $t['etsi_v_no_data'] ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-sleep h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_avg_sleep'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-bed"></i></span></div>
            <?php if ($avgSleep !== null): $sp = $ratio($avgSleep, $sleepTarget); ?>
                <p class="lt-stat-value"><?= $num($avgSleep) ?> <small><?= $t['etsi_v_h_night'] ?></small></p>
                <div class="lt-stat-bar" role="progressbar" aria-valuenow="<?= $sp ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_v_avg_sleep']) ?>"><span style="width: <?= $sp ?>%"></span></div>
                <p class="lt-stat-legend"><?= sprintf($t['etsi_v_of_goal'], $sp, $num($sleepTarget) . ' h') ?></p>
            <?php else: ?>
                <p class="lt-stat-text">—</p>
                <p class="lt-stat-sub"><?= $t['etsi_v_no_data'] ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-lg-3 mb-4">
        <div class="lt-stat is-sport h-100">
            <div class="lt-stat-head"><span class="lt-stat-label"><?= $t['etsi_v_days'] ?></span><span class="lt-stat-icon" aria-hidden="true"><i class="icofont-ui-calendar"></i></span></div>
            <p class="lt-stat-value"><?= $filledInPeriod ?> <small><?= sprintf($t['etsi_v_days_of'], $period['days']) ?></small></p>
            <div class="lt-stat-bar" role="progressbar" aria-valuenow="<?= $ratio($filledInPeriod, $period['days']) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_v_days']) ?>">
                <span style="width: <?= $ratio($filledInPeriod, $period['days']) ?>%"></span>
            </div>
            <p class="lt-stat-legend"><?= sprintf($t['etsi_v_sessions_done'], $sessions) ?></p>
        </div>
    </div>
</div>

<!-- 2. La case du jour · 3. calendrier du défi et courbe du poids -->
<section class="row" id="suivi" aria-labelledby="trackTitle">
    <h3 id="trackTitle" class="sr-only"><?= $t['etsi_p_tracking'] ?></h3>
    <div class="col-lg-5 mb-4">
        <div class="lt-prog-section h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center lt-gap mb-1">
                <h4 class="lt-section-title mb-0"><i class="icofont-ui-edit" aria-hidden="true"></i><?= $t['etsi_v_today'] ?></h4>
                <?php if ($period['open']): ?><span class="lt-progress-pill"><?= sprintf($t['etsi_v_day_of'], $period['day'], $period['days']) ?></span><?php endif; ?>
            </div>
            <p class="lt-today-date"><?= e($dayName($period['today'])) ?> <?= e($fmt($period['today'])) ?></p>

            <?php if (!$period['open']): ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
                <?php endif; ?>
                <div class="lt-chart-empty">
                    <i class="icofont-lock" aria-hidden="true"></i>
                    <p class="mb-0"><?= $period['ended'] ? sprintf($t['etsi_v_track_ended'], e($fmt($period['end']))) : sprintf($t['etsi_v_track_not_started'], e($fmt($period['start']))) ?></p>
                </div>
            <?php else: ?>
                <?php if ($editing): ?>
                    <p class="lt-today-status is-done"><i class="icofont-check-circled" aria-hidden="true"></i>
                        <span><?= $period['today'] === $period['end'] ? $t['etsi_v_track_saved_last'] : sprintf($t['etsi_v_track_saved'], e($fmt($tomorrow))) ?></span></p>
                <?php else: ?>
                    <p class="lt-today-status"><i class="icofont-clock-time" aria-hidden="true"></i><span><?= $t['etsi_v_track_todo'] ?></span></p>
                <?php endif; ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
                <?php endif; ?>
                <form method="POST" action="index.php?page=etsi_programme&amp;id=<?= $p->getId() ?>#suivi" <?= validationAttrs($t) ?>>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="poids"><?= $t['etsi_p_f_poids'] ?> <small class="text-muted">(kg)</small></label>
                            <input type="number" id="poids" name="poids" class="form-control" data-rule="number" data-min="30" data-max="250" data-decimal step="0.1" min="30" max="250" inputmode="decimal" value="<?= e($old['poids']) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label for="eau_l"><?= $t['etsi_p_f_eau_l'] ?> <small class="text-muted">(L)</small></label>
                            <input type="number" id="eau_l" name="eau_l" class="form-control" data-rule="number" data-min="0" data-max="8" data-decimal step="0.1" min="0" max="8" inputmode="decimal" value="<?= e($old['eau_l']) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label for="sommeil_h"><?= $t['etsi_p_f_sommeil_h'] ?> <small class="text-muted">(h)</small></label>
                            <input type="number" id="sommeil_h" name="sommeil_h" class="form-control" data-rule="number" data-min="0" data-max="16" data-decimal step="0.5" min="0" max="16" inputmode="decimal" value="<?= e($old['sommeil_h']) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label for="seances"><?= $t['etsi_p_f_seances'] ?></label>
                            <input type="number" id="seances" name="seances" class="form-control" data-rule="number" data-min="0" data-max="5" step="1" min="0" max="5" inputmode="numeric" value="<?= e($old['seances']) ?>">
                        </div>
                        <div class="form-group col-12">
                            <label for="humeur"><?= $t['etsi_p_f_humeur'] ?></label>
                            <select id="humeur" name="humeur" class="form-control">
                                <option value=""><?= $t['etsi_p_mood_none'] ?></option>
                                <?php for ($m = 1; $m <= 5; $m++): ?>
                                    <option value="<?= $m ?>" <?= $old['humeur'] === (string) $m ? 'selected' : '' ?>><?= $t['etsi_p_mood_' . $m] ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="note"><?= $t['etsi_p_f_note'] ?> <small class="text-muted">(<?= $t['rap_optional'] ?>)</small></label>
                        <input type="text" id="note" name="note" class="form-control" maxlength="200" value="<?= e($old['note']) ?>" placeholder="<?= e($t['etsi_p_note_ph']) ?>">
                    </div>
                    <p class="lt-note"><?= $t['etsi_p_track_help'] ?></p>
                    <button type="submit" class="btn btn-main btn-round-full btn-block"><?= $editing ? $t['etsi_v_track_update'] : $t['etsi_v_track_save'] ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-7 mb-4">
        <div class="lt-prog-section mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center lt-gap mb-1">
                <h4 class="lt-section-title mb-0"><i class="icofont-ui-calendar" aria-hidden="true"></i><?= $t['etsi_v_calendar'] ?></h4>
                <span class="lt-progress-pill"><?= sprintf($t['etsi_week_of'], $weekIndex + 1, count($calendar)) ?></span>
            </div>
            <p class="lt-note mb-3"><?= sprintf($t['etsi_v_period'], e($fmt($period['start'])), e($fmt($period['end']))) ?></p>
            <ol class="lt-etsi-cal-week" aria-label="<?= e(sprintf($t['etsi_week_of'], $weekIndex + 1, count($calendar))) ?>">
                <?php foreach ($calendar[$weekIndex] as $d): ?>
                    <li class="lt-etsi-cal-day is-<?= $d['status'] ?><?= $d['now'] ? ' is-now' : '' ?>" title="<?= e($dayName($d['date']) . ' ' . $fmt($d['date']) . ' · ' . $statusLabel[$d['status']]) ?>">
                        <small><?= e($lang === 'ar' ? $dayName($d['date']) : mb_substr($dayName($d['date']), 0, 3)) ?></small>
                        <strong><?= e(date('d/m', strtotime($d['date']))) ?></strong>
                        <i class="<?= $statusIcon[$d['status']] ?>" aria-hidden="true"></i>
                        <span class="sr-only"><?= e($statusLabel[$d['status']]) ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <ul class="lt-etsi-cal-legend" aria-hidden="true">
                <?php foreach ($statusLabel as $key => $label): ?><li class="is-<?= $key ?>"><?= e($label) ?></li><?php endforeach; ?>
            </ul>
            <?php if (count($calendar) > 1): ?>
                <details class="lt-more mt-2">
                    <summary><?= sprintf($t['etsi_v_cal_full'], count($calendar)) ?></summary>
                    <div class="lt-etsi-cal-full">
                        <?php foreach ($calendar as $w => $days): ?>
                            <div class="lt-etsi-cal-row">
                                <span class="lt-etsi-cal-label"><?= sprintf($t['etsi_v_week_short'], $w + 1) ?></span>
                                <?php foreach ($days as $d): ?>
                                    <span class="lt-etsi-cal-mini is-<?= $d['status'] ?><?= $d['now'] ? ' is-now' : '' ?>" title="<?= e($dayName($d['date']) . ' ' . $fmt($d['date']) . ' · ' . $statusLabel[$d['status']]) ?>"><?= (int) date('j', strtotime($d['date'])) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
        <div class="lt-prog-section">
            <h4 class="lt-section-title"><i class="icofont-chart-line-alt" aria-hidden="true"></i><?= $t['etsi_p_weight_curve'] ?></h4>
            <?php if ($chart): ?>
                <svg class="lt-etsi-chart" viewBox="0 0 <?= $chart['W'] ?> <?= $chart['H'] ?>" role="img" aria-label="<?= e($t['etsi_p_weight_curve']) ?>">
                    <?php foreach ([$chart['lo'], ($chart['lo'] + $chart['hi']) / 2, $chart['hi']] as $g):
                        $gy = round($chart['pt'] + ($chart['hi'] - $g) * ($chart['H'] - $chart['pt'] - $chart['pb']) / max(1, $chart['hi'] - $chart['lo']), 1); ?>
                        <line x1="<?= $chart['pl'] ?>" x2="<?= $chart['W'] - $chart['pr'] ?>" y1="<?= $gy ?>" y2="<?= $gy ?>" class="grid"/>
                        <text x="<?= $chart['pl'] - 6 ?>" y="<?= $gy + 4 ?>" text-anchor="end"><?= $num($g) ?></text>
                    <?php endforeach; ?>
                    <polyline class="change" points="<?= implode(' ', array_map(fn($pt) => $pt[0] . ',' . $pt[1], $chart['pts'])) ?>"/>
                    <?php foreach ($chart['pts'] as $i => [$x, $y, $s]): ?>
                        <circle cx="<?= $x ?>" cy="<?= $y ?>" r="4" class="change-dot"><title><?= e($fmt($s->getDate())) ?> : <?= $num($s->getPoids()) ?> kg</title></circle>
                        <?php if ($i === 0 || $i === count($chart['pts']) - 1): ?>
                            <text x="<?= $x ?>" y="<?= $chart['H'] - 8 ?>" text-anchor="<?= $i === 0 ? 'start' : 'end' ?>"><?= e(date('d/m', strtotime($s->getDate()))) ?></text>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </svg>
            <?php else: ?>
                <div class="lt-chart-empty">
                    <i class="icofont-chart-line" aria-hidden="true"></i>
                    <p class="mb-0"><?= $t['etsi_p_curve_empty'] ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- 4. Étapes hebdomadaires -->
<section class="lt-prog-section mb-4" id="semaines" aria-labelledby="weeksTitle">
    <div class="d-flex flex-wrap justify-content-between align-items-center lt-gap mb-2">
        <h4 id="weeksTitle" class="lt-section-title mb-0"><i class="icofont-flag" aria-hidden="true"></i><?= $t['etsi_p_milestones'] ?></h4>
        <span class="lt-progress-pill"><?= sprintf($t['etsi_p_weeks_done'], count($p->getSemainesFaites()), $p->getDureeSemaines()) ?></span>
    </div>
    <div class="lt-stat-bar mb-3" role="progressbar" aria-valuenow="<?= $p->getProgression() ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['etsi_p_progress']) ?>">
        <span style="width: <?= $p->getProgression() ?>%"></span>
    </div>
    <div class="lt-weeks">
        <?php foreach ((array) ($c['semaines'] ?? []) as $w):
            // Étape terminée automatiquement quand les 7 jours de la semaine sont passés (calendrier du défi)
            $n = (int) ($w['semaine'] ?? 0); $isDone = in_array($n, $p->getSemainesFaites(), true);
            $weekDays = $calendar[$n - 1] ?? [];
            $daysFilled = count(array_filter($weekDays, fn($d) => $d['status'] === 'done'));
            $state = $isDone ? 'done' : ($n === $week ? 'current' : 'future'); ?>
            <div class="lt-week <?= $isDone ? 'is-done' : '' ?> <?= $n === $week ? 'is-current' : '' ?>">
                <span class="lt-etsi-check is-<?= $state ?>" title="<?= e($t['etsi_v_step_' . $state]) ?>">
                    <i class="<?= ['done' => 'icofont-check', 'current' => 'icofont-clock-time', 'future' => 'icofont-lock'][$state] ?>" aria-hidden="true"></i>
                    <span class="sr-only"><?= sprintf($t['etsi_week_n'], $n) ?> : <?= $t['etsi_v_step_' . $state] ?></span>
                </span>
                <div>
                    <small><?= sprintf($t['etsi_week_n'], $n) ?><?= $n === $week ? ' · ' . $t['etsi_this_week'] : '' ?><?= trim((string) ($w['focus'] ?? '')) !== '' ? ' · ' . e((string) $w['focus']) : '' ?></small>
                    <p class="mb-0"><?= e((string) ($w['objectif'] ?? '')) ?></p>
                    <?php if ($weekDays && $state !== 'future'): ?>
                        <small class="lt-week-days"><?= sprintf($t['etsi_v_week_days'], $daysFilled, count($weekDays)) ?></small>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- 5. Historique : les journées passées sont fermées -->
<section class="lt-prog-section mb-4" aria-labelledby="historyTitle">
    <div class="d-flex flex-wrap justify-content-between align-items-center lt-gap mb-2">
        <h4 id="historyTitle" class="lt-section-title mb-0"><i class="icofont-list" aria-hidden="true"></i><?= $t['etsi_v_history'] ?></h4>
        <span class="lt-note"><?= sprintf($t['etsi_v_days_count'], count($suivis)) ?></span>
    </div>
    <?php if (!$suivis): ?>
        <div class="lt-chart-empty">
            <i class="icofont-ui-calendar" aria-hidden="true"></i>
            <p class="mb-0"><?= $t['etsi_p_track_empty'] ?></p>
        </div>
    <?php else: ?>
        <div class="table-responsive lt-track-wrap">
            <table class="table table-sm lt-track-table mb-0">
                <thead><tr><th><?= $t['etsi_p_f_date_suivi'] ?></th><th><?= $t['etsi_p_f_poids'] ?></th><th><?= $t['etsi_p_f_eau_l'] ?></th><th><?= $t['etsi_p_f_sommeil_h'] ?></th><th><?= $t['etsi_p_f_seances'] ?></th><th><?= $t['etsi_p_f_humeur'] ?></th><th><span class="sr-only"><?= $t['btn_edit'] ?></span></th></tr></thead>
                <tbody>
                <?php foreach (array_reverse($suivis) as $s): /** @var SuiviModel $s */ $isToday = $s->getDate() === $period['today']; ?>
                    <tr class="<?= $isToday ? 'is-today' : '' ?>">
                        <td><?= e($fmt($s->getDate())) ?><?php if ($s->getNote() !== ''): ?><br><small class="text-muted"><?= e($s->getNote()) ?></small><?php endif; ?></td>
                        <td><?= $s->getPoids() !== null ? $num($s->getPoids()) . ' kg' : '—' ?></td>
                        <td><?= $s->getEau() !== null ? $num($s->getEau()) . ' L' : '—' ?></td>
                        <td><?= $s->getSommeil() !== null ? $num($s->getSommeil()) . ' h' : '—' ?></td>
                        <td><?= $s->getSeances() ?? '—' ?></td>
                        <td><?= $s->getHumeur() !== null ? '<span class="lt-mood is-' . (int) $s->getHumeur() . '">' . $t['etsi_p_mood_' . $s->getHumeur()] . '</span>' : '—' ?></td>
                        <td class="text-nowrap">
                            <?php if ($isToday && $period['open']): ?>
                                <a class="btn btn-sm btn-link" href="#suivi" title="<?= e($t['etsi_v_track_update']) ?>"><i class="icofont-ui-edit" aria-hidden="true"></i><span class="sr-only"><?= $t['etsi_v_track_update'] ?></span></a>
                                <form method="POST" action="index.php?page=etsi_suivi_delete" class="lt-inline-form" data-confirm="<?= e($t['etsi_p_confirm_track_delete']) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $s->getId() ?>">
                                    <button type="submit" class="btn btn-sm btn-link text-danger" title="<?= e($t['btn_delete']) ?>"><i class="icofont-ui-delete" aria-hidden="true"></i><span class="sr-only"><?= $t['btn_delete'] ?></span></button>
                                </form>
                            <?php else: ?>
                                <span class="lt-locked" title="<?= e($t['etsi_v_locked']) ?>"><i class="icofont-lock" aria-hidden="true"></i><span class="sr-only"><?= $t['etsi_v_locked'] ?></span></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
