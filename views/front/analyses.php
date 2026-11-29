<?php
/**
 * views/front/analyses.php
 * Page principale du module Analyses sanguines : dernières valeurs, bilans, comparaison.
 * Variables : $bilans (BilanModel[]), $allBilans, $counts, $latest, $stats, $filters, $page, $pages, $total,
 *             $owners, $ownerKey, $patientName, $dossierLink, $flash
 */
$qs = fn(array $extra): string => http_build_query(array_filter(['page' => 'analyses', 'q' => $filters['q'], 'f' => $filters['f']] + $extra, fn($v) => $v !== '' && $v !== null));
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/analyses.css')) ?>">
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
                    <span class="text-white"><?= e($patientName) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($t['mod_analyses']) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section an-page">
    <div class="container">
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?= anOwnerPicker($owners, $ownerKey, 'analyses', $t) ?>

        <div class="an-toolbar">
            <p class="an-lead mb-0"><?= e($t['an_lead']) ?></p>
            <div class="an-actions">
                <a class="btn btn-main btn-round-full" href="index.php?page=scan_bilan"><i class="icofont-search-document mr-1" aria-hidden="true"></i><?= e($t['an_btn_read']) ?></a>
                <a class="btn btn-outline-secondary btn-round-full" href="index.php?page=scan_bilan&amp;manual=1"><?= e($t['an_btn_manual']) ?></a>
            </div>
        </div>

        <?php if ($stats['n'] === 0): ?>
            <div class="lt-card text-center an-empty">
                <i class="icofont-blood an-empty-icon" aria-hidden="true"></i>
                <h2 class="an-h2 mb-3"><?= e($t['an_empty_title']) ?></h2>
                <p class="mb-2"><?= e($t['an_empty_text']) ?></p>
                <ol class="an-steps">
                    <li><?= e($t['an_empty_step1']) ?></li>
                    <li><?= e($t['an_empty_step2']) ?></li>
                    <li><?= e($t['an_empty_step3']) ?></li>
                </ol>
            </div>
        <?php else: ?>

            <div class="row an-stats">
                <div class="col-sm-4 mb-3"><div class="lt-card an-stat"><span class="an-stat-value"><?= (int) $stats['n'] ?></span><span class="an-stat-label"><?= e($t['an_stat_bilans']) ?></span></div></div>
                <div class="col-sm-4 mb-3"><div class="lt-card an-stat"><span class="an-stat-value"><?= e(anDate($stats['last'])) ?></span><span class="an-stat-label"><?= e($t['an_stat_last']) ?></span></div></div>
                <div class="col-sm-4 mb-3"><div class="lt-card an-stat"><span class="an-stat-value"><?= (int) $stats['hors'] ?></span><span class="an-stat-label"><?= e($t['an_stat_abnormal']) ?></span></div></div>
            </div>

            <!-- Dernière valeur de chaque analyse -->
            <div class="lt-card mb-4" id="latest">
                <h2 class="an-h2 mb-1"><?= e($t['an_latest_title']) ?></h2>
                <p class="an-muted"><?= e($t['an_latest_sub']) ?></p>
                <div class="table-responsive">
                    <table class="table an-table">
                        <thead>
                        <tr>
                            <th scope="col"><?= e($t['an_col_analysis']) ?></th>
                            <th scope="col"><?= e($t['an_col_value']) ?></th>
                            <th scope="col"><?= e($t['an_col_status']) ?></th>
                            <th scope="col"><?= e($t['an_col_trend']) ?></th>
                            <th scope="col"><?= e($t['an_col_date']) ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($latest as $row): $r = $row['last']; ?>
                            <tr>
                                <th scope="row">
                                    <?php if ($dossierLink && count($row['values']) > 1): ?>
                                        <a class="lt-link" href="index.php?page=dossier_analysis&amp;owner=<?= e($ownerKey) ?>&amp;titre=<?= e(rawurlencode($r->getNom())) ?>" title="<?= e($t['an_see_curve']) ?>"><?= e(AnalyseController::displayName($r, $t)) ?></a>
                                    <?php else: ?>
                                        <?= e(AnalyseController::displayName($r, $t)) ?>
                                    <?php endif; ?>
                                </th>
                                <td><strong><?= e(anNum($r->getValeur())) ?></strong> <?= e($r->getUnite()) ?><br><span class="an-muted"><?= e(anRange($r->getRefMin(), $r->getRefMax())) ?></span></td>
                                <td><?= anChip($r->getStatut(), $t) ?></td>
                                <td><?= anSpark($row['values']) ?> <?= anEvo($row['evo'], $t) ?></td>
                                <td><a class="lt-link" href="index.php?page=analyse_bilan&amp;id=<?= (int) $row['bilan'] ?>"><?= e(anDate($row['date'])) ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Bilans enregistrés -->
            <div class="lt-card mb-4" id="bilans">
                <div class="an-list-head">
                    <h2 class="an-h2 mb-0"><?= e($t['an_list_title']) ?> <span class="an-muted">(<?= (int) $total ?>)</span></h2>
                    <form method="GET" action="index.php" class="an-filter" role="search">
                        <input type="hidden" name="page" value="analyses">
                        <label class="sr-only" for="an-q"><?= e($t['an_search']) ?></label>
                        <input type="search" id="an-q" name="q" class="form-control form-control-sm" maxlength="60" value="<?= e($filters['q']) ?>" placeholder="<?= e($t['an_search']) ?>">
                        <label class="an-check"><input type="checkbox" name="f" value="abnormal" <?= $filters['f'] === 'abnormal' ? 'checked' : '' ?>> <?= e($t['an_only_abnormal']) ?></label>
                        <button type="submit" class="btn btn-sm btn-main"><?= e($t['btn_search'] ?? 'OK') ?></button>
                    </form>
                </div>
                <?php if (!$bilans): ?>
                    <p class="an-muted mt-3 mb-0"><?= e($t['an_no_match']) ?></p>
                <?php else: ?>
                    <ul class="an-bilans">
                        <?php foreach ($bilans as $b): $c = $counts[$b->getId()] ?? ['n' => 0, 'hors' => 0]; ?>
                            <li class="an-bilan <?= $b->isHorsNorme() ? 'is-abnormal' : '' ?>">
                                <a href="index.php?page=analyse_bilan&amp;id=<?= $b->getId() ?>">
                                    <span class="an-bilan-date"><?= e(anDate($b->getDateBilan())) ?></span>
                                    <span class="an-bilan-title"><?= e($b->getTitre()) ?><?php if ($b->getFichier()): ?> <i class="icofont-attachment" aria-label="<?= e($t['an_has_file']) ?>"></i><?php endif; ?></span>
                                    <span class="an-muted"><?= e($b->getLaboratoire()) ?></span>
                                    <span class="an-bilan-count">
                                        <?= sprintf(e($t['an_n_results']), $c['n']) ?>
                                        <?php if ($c['hors'] > 0): ?>
                                            · <span class="an-chip an-chip-eleve"><span aria-hidden="true">!</span> <?= sprintf(e($t['an_n_abnormal']), $c['hors']) ?></span>
                                        <?php else: ?>
                                            · <span class="an-chip an-chip-normal"><span aria-hidden="true">✓</span> <?= e($t['an_all_normal']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($pages > 1): ?>
                        <nav aria-label="<?= e($t['an_pages']) ?>"><ul class="pagination pagination-sm mt-3 mb-0">
                            <?php for ($i = 1; $i <= $pages; $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="index.php?<?= e($qs(['p' => $i > 1 ? $i : ''])) ?>#bilans" <?= $i === $page ? 'aria-current="page"' : '' ?>><?= $i ?></a></li>
                            <?php endfor; ?>
                        </ul></nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if (count($allBilans) > 1): ?>
                <!-- Comparer deux bilans -->
                <div class="lt-card mb-4">
                    <h2 class="an-h2 mb-3"><?= e($t['an_compare_title']) ?></h2>
                    <form method="GET" action="index.php" class="an-compare-form">
                        <input type="hidden" name="page" value="analyse_compare">
                        <label for="an-a"><?= e($t['an_compare_from']) ?></label>
                        <select id="an-a" name="a" class="form-control form-control-sm">
                            <?php foreach ($allBilans as $i => $b): ?>
                                <option value="<?= $b->getId() ?>" <?= $i === 1 ? 'selected' : '' ?>><?= e(anDate($b->getDateBilan()) . ' · ' . $b->getTitre()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="an-b"><?= e($t['an_compare_to']) ?></label>
                        <select id="an-b" name="b" class="form-control form-control-sm">
                            <?php foreach ($allBilans as $i => $b): ?>
                                <option value="<?= $b->getId() ?>" <?= $i === 0 ? 'selected' : '' ?>><?= e(anDate($b->getDateBilan()) . ' · ' . $b->getTitre()) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-main"><?= e($t['an_btn_compare']) ?></button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <p class="an-disclaimer"><?= e($t['an_disclaimer']) ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/analyses.js')) ?>"></script>
</body>
</html>
