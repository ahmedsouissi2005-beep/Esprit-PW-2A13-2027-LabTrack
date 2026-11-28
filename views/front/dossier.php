<?php
/**
 * views/front/dossier.php
 * Page principale "Mon dossier médical" (frontoffice, template Novena).
 * Variables : $pageTitle, $currentPage, $user, $dossier (DossierModel|null), $flash
 * et, si le dossier existe : $filters, $counts, $totalCount, $groupes, $alertes, $meds,
 * $timeline, $stats, $completude
 */
require_once __DIR__ . '/../dossier_helpers.php';

$age = $dossier ? DossierController::age($dossier->getDateNaissance()) : null;
$faces = dmFaces();

if ($dossier) {
    /** Adresse de la page avec les filtres actuels, dont certains remplacés */
    $url = function (array $over = []) use ($filters): string {
        $params = array_merge(['page' => 'dossier', 'type' => $filters['type'], 'period' => $filters['period'], 'q' => $filters['q']], $over);
        $params = array_filter($params, fn($v) => $v !== '' && $v !== 'all' && $v !== null);
        return 'index.php?' . http_build_query($params);
    };
    // Les 6 grandes cartes : [icône, types comptés, filtre, type proposé à l'ajout]
    $cards = [
        'analyse'    => ['icofont-blood',       ['analyse'],              'analyse',    'analyse'],
        'medicament' => ['icofont-pills',       ['medicament'],           'medicament', 'medicament'],
        'symptome'   => ['icofont-thermometer', ['symptome'],             'symptome',   'symptome'],
        'lifestyle'  => ['icofont-heart-beat',  DossierController::LIFESTYLE, 'lifestyle', 'sommeil'],
        'visite'     => ['icofont-stethoscope', ['visite'],               'visite',     'visite'],
        'note'       => ['icofont-notepad',     ['note'],                 'note',       'note'],
    ];
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/dossier.css')) ?>">
</head>
<body id="top">
<?php require_once __DIR__ . '/includes/spinner.php'; ?>
<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<section class="page-title bg-1">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= e($patientName) ?><?= $age !== null ? ' · ' . $age . ' ' . e($t['dm_years']) : '' ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($t['mod_dossier']) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section dm-page">
    <div class="container">
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?php if (count($owners) > 1): ?>
            <!-- Dossier de qui : moi, ou un profil à charge d'une famille dont je suis gestionnaire / aidant -->
            <form method="GET" action="index.php" class="dm-owner mb-4">
                <input type="hidden" name="page" value="dossier">
                <label for="dm-owner"><i class="icofont-users-alt-4 mr-1" aria-hidden="true"></i><?= e($t['dm_owner_label']) ?></label>
                <select id="dm-owner" name="owner" class="form-control form-control-sm" data-autosubmit-select>
                    <?php foreach ($owners as $key => $o): ?>
                        <option value="<?= e($key) ?>" <?= $ownerKey === $key ? 'selected' : '' ?>><?= e($o['self'] ? $t['dm_owner_me'] : sprintf($t['dm_owner_dependent'], $o['label'], $o['family'])) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-main">OK</button></noscript>
            </form>
        <?php endif; ?>

        <?php if (!$dossier): ?>
            <!-- Pas encore de dossier -->
            <div class="lt-card text-center dm-empty-big">
                <i class="icofont-patient-file dm-empty-icon" aria-hidden="true"></i>
                <h2 class="title-color mb-3"><?= e($t['dm_no_dossier_title']) ?></h2>
                <p class="mb-4"><?= e($t['dm_no_dossier_text']) ?></p>
                <a class="btn btn-main btn-round-full" href="index.php?page=dossier_edit"><?= e($t['dm_create_dossier']) ?></a>
            </div>
        <?php else: ?>

        <!-- Barre d'outils : taille du texte, ajouter, mode consultation, modifier -->
        <div class="dm-toolbar">
            <div class="dm-fs" role="group" aria-label="<?= e($t['dm_text_size']) ?>">
                <span class="dm-fs-label"><?= e($t['dm_text_size']) ?></span>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-fs="-1" aria-label="<?= e($t['dm_text_smaller']) ?>">A−</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-fs="1" aria-label="<?= e($t['dm_text_bigger']) ?>">A+</button>
            </div>
            <div class="dm-toolbar-actions">
                <a class="btn btn-main btn-round-full btn-sm" href="index.php?page=dossier_entry"><i class="icofont-plus mr-1"></i><?= e($t['dm_add']) ?></a>
                <form method="POST" action="index.php?page=dossier_consult_start" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-main-2 btn-round-full btn-sm"><i class="icofont-doctor mr-1"></i><?= e($t['dm_consult_btn']) ?></button>
                </form>
                <a class="btn btn-outline-secondary btn-round-full btn-sm" href="index.php?page=dossier_edit"><i class="icofont-ui-edit mr-1"></i><?= e($t['dm_edit_dossier']) ?></a>
            </div>
        </div>

        <div class="dm-body">

        <!-- ESSENTIEL + complétude -->
        <div class="row">
            <div class="col-lg-8 mb-4">
                <section class="dm-essential" aria-labelledby="essTitle">
                    <h2 id="essTitle"><i class="icofont-first-aid mr-2" aria-hidden="true"></i><?= e($t['dm_essential']) ?></h2>
                    <dl class="dm-ess-grid">
                        <div><dt><?= e($t['dm_groupe']) ?></dt><dd><?= $dossier->getGroupeSanguin() !== null ? e($dossier->getGroupeSanguin()) : '<span class="dm-missing">' . e($t['dm_not_filled']) . '</span>' ?></dd></div>
                        <div><dt><?= e($t['dm_allergies']) ?></dt><dd><?= $dossier->getAllergies() !== null ? e($dossier->getAllergies()) : '<span class="dm-missing">' . e($t['dm_not_filled']) . '</span>' ?></dd></div>
                        <div><dt><?= e($t['dm_chroniques']) ?></dt><dd><?= $dossier->getMaladiesChroniques() !== null ? e($dossier->getMaladiesChroniques()) : '<span class="dm-missing">' . e($t['dm_not_filled']) . '</span>' ?></dd></div>
                        <div><dt><?= e($t['dm_contact']) ?></dt><dd>
                            <?php if ($dossier->getContactNom() !== null): ?>
                                <?= e($dossier->getContactNom()) ?> · <span dir="ltr"><?= e(dmPhone($dossier->getContactTel())) ?></span>
                            <?php else: ?><span class="dm-missing"><?= e($t['dm_not_filled']) ?></span><?php endif; ?>
                        </dd></div>
                        <div class="dm-ess-wide"><dt><?= e($t['dm_meds_now']) ?></dt><dd>
                            <?php if (!empty($rappelsMeds)): ?>
                                <!-- Traitements du module Rappels & visites : pas besoin de les saisir une 2e fois ici -->
                                <ul class="dm-meds dm-meds-rappels">
                                    <?php foreach ($rappelsMeds as $rm): ?>
                                        <li><i class="icofont-alarm" aria-hidden="true"></i> <strong><?= e($rm['medicament']) ?></strong><?= $rm['dose'] !== '' ? ' · ' . e($rm['dose']) : '' ?> <span class="dm-muted">(<?= e($rm['heures']) ?>)</span></li>
                                    <?php endforeach; ?>
                                </ul>
                                <p class="dm-muted small mb-2"><?= e($t['dm_rappels_source']) ?> <a href="index.php?page=rappels&amp;tab=medicines"><?= e($t['dm_rappels_manage']) ?></a></p>
                            <?php endif; ?>
                            <?php if (empty($meds) && empty($rappelsMeds)): ?>
                                <span class="dm-missing"><?= e($t['dm_no_meds']) ?></span>
                            <?php elseif (empty($meds)): ?>
                            <?php else: ?>
                                <ul class="dm-meds">
                                    <?php foreach ($meds as $m): ?>
                                        <li><i class="icofont-pills" aria-hidden="true"></i> <strong><?= e($m->getTitre()) ?></strong><?= $m->getNotes() !== null ? ' — ' . e(mb_strimwidth($m->getNotes(), 0, 80, '…')) : '' ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </dd></div>
                    </dl>
                </section>
            </div>
            <div class="col-lg-4 mb-4">
                <section class="lt-card dm-complete h-100" aria-labelledby="compTitle">
                    <h2 class="dm-h2" id="compTitle"><?= e($t['dm_complete_title']) ?></h2>
                    <div class="dm-progress" role="progressbar" aria-valuenow="<?= $completude['pct'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($t['dm_complete_title']) ?>">
                        <div class="dm-progress-bar" style="width: <?= (int) $completude['pct'] ?>%"></div>
                    </div>
                    <p class="dm-progress-text"><strong><?= $completude['pct'] ?>%</strong> — <?= $completude['pct'] === 100 ? e($t['dm_complete_ok']) : e($t['dm_complete_more']) ?></p>
                    <?php if (!empty($completude['missing'])): ?>
                        <ul class="dm-missing-list">
                            <?php foreach ($completude['missing'] as $m): ?>
                                <li><i class="icofont-simple-right" aria-hidden="true"></i> <?= e($t['dm_miss_' . $m]) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </div>

        <!-- ALERTES : derniers résultats hors plage -->
        <?php if (!empty($alertes)): ?>
            <section class="dm-alert-box mb-4" aria-labelledby="alertTitle">
                <h2 id="alertTitle"><i class="icofont-exclamation-tringle mr-2" aria-hidden="true"></i><?= e($t['dm_alerts_title']) ?></h2>
                <ul>
                    <?php foreach ($alertes as $g): $d = $g['dernier']; ?>
                        <li>
                            <a href="index.php?page=dossier_analysis&amp;titre=<?= urlencode($g['titre']) ?>"><strong><?= e($g['titre']) ?></strong></a> :
                            <?= e(dmNum($d->getValeur())) ?> <?= e((string) $d->getUnite()) ?> <?= dmStatusChip($g['statut'], $t) ?>
                            <span class="dm-muted">(<?= e(dmDate($d->getDateEntree())) ?>)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="dm-disclaimer"><?= e($t['dm_disclaimer']) ?></p>
            </section>
        <?php endif; ?>

        <!-- SIX GRANDES CARTES -->
        <h2 class="dm-h2 mb-3"><?= e($t['dm_overview']) ?></h2>
        <div class="row dm-cards mb-4">
            <?php foreach ($cards as $key => [$icon, $types, $filter, $addType]):
                $n = 0;
                foreach ($types as $ty) { $n += $counts[$ty] ?? 0; } ?>
                <div class="col-6 col-md-4 mb-3">
                    <div class="dm-card <?= $filters['type'] === $filter ? 'is-active' : '' ?>">
                        <a class="dm-card-main" href="<?= e($url(['type' => $filter, 'p' => ''])) ?>#timeline">
                            <i class="<?= $icon ?>" aria-hidden="true"></i>
                            <span class="dm-card-title"><?= e($t['dm_card_' . $key]) ?></span>
                            <span class="dm-card-count"><?= $n ?> <?= e($n > 1 ? $t['dm_entries'] : $t['dm_entry']) ?></span>
                        </a>
                        <?php $addHref = $key === 'analyse' ? $analysisUrl : 'index.php?page=dossier_entry&type=' . $addType; ?>
                        <a class="dm-card-add" href="<?= e($addHref) ?>" aria-label="<?= e($key === 'analyse' ? $analysisLabel : $t['dm_add'] . ' : ' . $t['dm_card_' . $key]) ?>">+</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Accès de l'administration à ce dossier (transparence) -->
        <section class="dm-access mb-4" aria-labelledby="accessTitle">
            <h2 class="dm-h3" id="accessTitle"><i class="icofont-eye-alt mr-1" aria-hidden="true"></i><?= e($t['dm_access_title']) ?></h2>
            <?php if (empty($accessLog)): ?>
                <p class="dm-muted mb-0"><?= e($t['dm_access_none']) ?></p>
            <?php else: ?>
                <ul class="mb-0">
                    <?php foreach ($accessLog as $a): ?>
                        <li><?= e(dmDate(substr($a['created_at'], 0, 10))) ?> <?= e(substr($a['created_at'], 11, 5)) ?> · <strong><?= e($a['admin_nom'] ?? $t['dm_access_admin']) ?></strong> <?= e($t[['view' => 'dm_access_view', 'edit' => 'dm_access_edit', 'create' => 'dm_access_create', 'entry' => 'dm_access_entry'][$a['action']] ?? 'dm_access_view']) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- ANALYSES groupées par nom -->
        <section class="mb-5" id="analyses" aria-labelledby="anTitle">
            <div class="dm-section-head">
                <h2 class="dm-h2" id="anTitle"><?= e($t['dm_analyses_title']) ?></h2>
                <a class="btn btn-main btn-round-full btn-sm" href="<?= e($analysisUrl) ?>"><i class="icofont-plus mr-1"></i><?= e($analysisLabel) ?></a>
                <form method="GET" action="index.php" class="dm-search" role="search">
                    <input type="hidden" name="page" value="dossier">
                    <?php if ($filters['type'] !== ''): ?><input type="hidden" name="type" value="<?= e($filters['type']) ?>"><?php endif; ?>
                    <?php if ($filters['period'] !== 'all'): ?><input type="hidden" name="period" value="<?= e($filters['period']) ?>"><?php endif; ?>
                    <label class="sr-only" for="q"><?= e($t['dm_search']) ?></label>
                    <input type="search" id="q" name="q" class="form-control" placeholder="<?= e($t['dm_search']) ?>" value="<?= e($filters['q']) ?>">
                    <button type="submit" class="btn btn-main btn-sm" aria-label="<?= e($t['btn_search']) ?>"><i class="icofont-search-1"></i></button>
                </form>
            </div>

            <?php if (empty($groupes)): ?>
                <div class="dm-empty">
                    <p><?= e($filters['q'] !== '' ? $t['dm_no_results'] : $t['dm_empty_analyses']) ?></p>
                    <?php if ($filters['q'] === ''): ?>
                        <a class="btn btn-main btn-round-full btn-sm" href="<?= e($analysisUrl) ?>"><?= e($analysisLabel) ?></a>
                        <?php if ($scanUrl === null): ?>
                            <p class="dm-muted mt-2 mb-0"><?= e($t['dm_analysis_manual_note']) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="dm-analyses">
                    <?php foreach ($groupes as $g): $d = $g['dernier']; ?>
                        <a class="dm-analysis dm-analysis-<?= e($g['statut']) ?>" href="index.php?page=dossier_analysis&amp;titre=<?= urlencode($g['titre']) ?>">
                            <span class="dm-analysis-name"><?= e($g['titre']) ?><small><?= $g['nb'] ?> <?= e($g['nb'] > 1 ? $t['dm_results'] : $t['dm_result']) ?></small></span>
                            <span class="dm-analysis-value"><strong><?= e(dmNum($d->getValeur())) ?></strong> <?= e((string) $d->getUnite()) ?></span>
                            <span class="dm-analysis-status"><?= dmStatusChip($g['statut'], $t) ?> <?= dmTrend($g['tendance'], $t) ?></span>
                            <span class="dm-analysis-spark"><?= dmSparkline($g['valeurs']) ?></span>
                            <span class="dm-analysis-date"><?= e(dmDate($d->getDateEntree())) ?></span>
                            <span class="dm-analysis-go"><?= e($t['dm_see_evolution']) ?> <i class="icofont-simple-right" aria-hidden="true"></i></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- MODE DE VIE -->
        <?php if ($stats['sleep_avg'] !== null || $stats['sport_week'] > 0): ?>
            <section class="mb-5" aria-labelledby="lifeTitle">
                <h2 class="dm-h2 mb-3" id="lifeTitle"><?= e($t['dm_lifestyle_title']) ?></h2>
                <div class="row">
                    <?php if ($stats['sleep_avg'] !== null): ?>
                        <div class="col-md-6 mb-3"><div class="dm-stat"><i class="icofont-bed" aria-hidden="true"></i><div><strong><?= e(dmNum($stats['sleep_avg'])) ?> h</strong><span><?= e($t['dm_sleep_avg']) ?></span></div></div></div>
                    <?php endif; ?>
                    <?php if ($stats['sport_week'] > 0): ?>
                        <div class="col-md-6 mb-3"><div class="dm-stat"><i class="icofont-runner-alt-1" aria-hidden="true"></i><div><strong><?= (int) $stats['sport_week'] ?> min</strong><span><?= e($t['dm_sport_week']) ?></span></div></div></div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- CHRONOLOGIE -->
        <section id="timeline" aria-labelledby="tlTitle">
            <div class="dm-section-head">
                <h2 class="dm-h2" id="tlTitle"><?= e($t['dm_timeline_title']) ?> <small class="dm-muted">(<?= (int) $timeline['total'] ?>)</small></h2>
                <form method="GET" action="index.php" class="dm-filters">
                    <input type="hidden" name="page" value="dossier">
                    <?php if ($filters['q'] !== ''): ?><input type="hidden" name="q" value="<?= e($filters['q']) ?>"><?php endif; ?>
                    <label class="sr-only" for="ftype"><?= e($t['dm_f_type']) ?></label>
                    <select id="ftype" name="type" class="form-control">
                        <option value=""><?= e($t['dm_all_types']) ?></option>
                        <option value="lifestyle" <?= $filters['type'] === 'lifestyle' ? 'selected' : '' ?>><?= e($t['dm_card_lifestyle']) ?></option>
                        <?php foreach (DossierController::TYPES as $ty): ?>
                            <option value="<?= e($ty) ?>" <?= $filters['type'] === $ty ? 'selected' : '' ?>><?= e($t['dm_type_' . $ty]) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="sr-only" for="fperiod"><?= e($t['dm_period']) ?></label>
                    <select id="fperiod" name="period" class="form-control">
                        <?php foreach (['all' => 'dm_period_all', '30' => 'dm_period_30', '90' => 'dm_period_90', '365' => 'dm_period_365'] as $val => $key): ?>
                            <option value="<?= e((string) $val) ?>" <?= $filters['period'] === (string) $val ? 'selected' : '' ?>><?= e($t[$key]) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-main btn-sm"><?= e($t['dm_filter']) ?></button>
                    <a class="btn btn-outline-secondary btn-sm" href="index.php?page=dossier#timeline"><?= e($t['btn_reset']) ?></a>
                </form>
            </div>

            <?php if (empty($timeline['rows'])): ?>
                <div class="dm-empty"><p><?= e($totalCount === 0 ? $t['dm_empty_timeline'] : $t['dm_no_results']) ?></p></div>
            <?php else: ?>
                <ol class="dm-timeline">
                    <?php foreach ($timeline['rows'] as $en): ?>
                        <li class="dm-tl-item dm-tl-<?= e($en->getType()) ?>">
                            <span class="dm-tl-icon" aria-hidden="true"><i class="<?= dmTypeIcon($en->getType()) ?>"></i></span>
                            <div class="dm-tl-body">
                                <div class="dm-tl-head">
                                    <span class="dm-tl-type"><?= e($t['dm_type_' . $en->getType()]) ?></span>
                                    <time datetime="<?= e($en->getDateEntree()) ?>"><?= e(dmDate($en->getDateEntree())) ?></time>
                                </div>
                                <div class="dm-tl-title"><?= e($en->getTitre()) ?></div>
                                <div class="dm-tl-detail"><?= dmEntrySummary($en, $t) ?></div>
                                <div class="dm-tl-actions">
                                    <a class="btn btn-sm btn-outline-secondary" href="index.php?page=dossier_entry&amp;id=<?= $en->getId() ?>"><?= e($t['btn_edit']) ?></a>
                                    <form method="POST" action="index.php?page=dossier_entry_delete" class="d-inline" data-confirm="<?= e($t['dm_confirm_delete_entry']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= $en->getId() ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= e($t['btn_delete']) ?></button>
                                    </form>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <?php if ($timeline['pages'] > 1): ?>
                    <nav class="dm-pager" aria-label="Pagination">
                        <?php if ($timeline['page'] > 1): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e($url(['p' => $timeline['page'] - 1])) ?>#timeline">« <?= e($t['dm_prev']) ?></a><?php endif; ?>
                        <span><?= $timeline['page'] ?> / <?= $timeline['pages'] ?></span>
                        <?php if ($timeline['page'] < $timeline['pages']): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e($url(['p' => $timeline['page'] + 1])) ?>#timeline"><?= e($t['dm_next']) ?> »</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <!-- Zone dangereuse -->
        <div class="dm-danger">
            <form method="POST" action="index.php?page=dossier_delete" data-confirm="<?= e($t['dm_confirm_delete_dossier']) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="icofont-ui-delete mr-1"></i><?= e($t['dm_delete_dossier']) ?></button>
            </form>
        </div>

        <p class="lt-note mt-4"><i class="icofont-lock mr-1"></i><?= e($t['dm_disclaimer']) ?></p>
        </div><!-- /.dm-body -->
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/dossier.js')) ?>"></script>
</body>
</html>
