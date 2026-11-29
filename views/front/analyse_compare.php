<?php
/**
 * views/front/analyse_compare.php
 * Comparaison de deux bilans de la même personne, de l'ancien ($a) vers le récent ($b).
 * Variables : $a, $b (BilanModel), $rows ([old, new, evo]), $summary, $person, $choices (BilanModel[])
 */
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

<section class="page-title bg-1 an-no-print">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= e($person) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($t['an_compare_title']) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section an-page">
    <div class="container">
        <p class="an-no-print"><a class="lt-link" href="index.php?page=analyses"><i class="icofont-long-arrow-left mr-1" aria-hidden="true"></i><?= e($t['an_back']) ?></a></p>

        <div class="an-print-head"><strong>LabTrack</strong> · <?= e($t['an_compare_title']) ?> · <?= e($person) ?></div>

        <form method="GET" action="index.php" class="lt-card an-compare-form mb-4 an-no-print">
            <input type="hidden" name="page" value="analyse_compare">
            <label for="an-a"><?= e($t['an_compare_from']) ?></label>
            <select id="an-a" name="a" class="form-control form-control-sm">
                <?php foreach ($choices as $c): ?>
                    <option value="<?= $c->getId() ?>" <?= $c->getId() === $a->getId() ? 'selected' : '' ?>><?= e(anDate($c->getDateBilan()) . ' · ' . $c->getTitre()) ?></option>
                <?php endforeach; ?>
            </select>
            <label for="an-b"><?= e($t['an_compare_to']) ?></label>
            <select id="an-b" name="b" class="form-control form-control-sm">
                <?php foreach ($choices as $c): ?>
                    <option value="<?= $c->getId() ?>" <?= $c->getId() === $b->getId() ? 'selected' : '' ?>><?= e(anDate($c->getDateBilan()) . ' · ' . $c->getTitre()) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-main"><?= e($t['an_btn_compare']) ?></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-print><i class="icofont-print mr-1" aria-hidden="true"></i><?= e($t['an_btn_print']) ?></button>
        </form>

        <div class="row an-stats">
            <div class="col-sm-4 mb-3"><div class="lt-card an-stat an-stat-better"><span class="an-stat-value"><?= (int) $summary['better'] ?></span><span class="an-stat-label"><?= e($t['an_verdict_better']) ?></span></div></div>
            <div class="col-sm-4 mb-3"><div class="lt-card an-stat"><span class="an-stat-value"><?= (int) $summary['stable'] ?></span><span class="an-stat-label"><?= e($t['an_verdict_stable']) ?></span></div></div>
            <div class="col-sm-4 mb-3"><div class="lt-card an-stat an-stat-worse"><span class="an-stat-value"><?= (int) $summary['worse'] ?></span><span class="an-stat-label"><?= e($t['an_verdict_worse']) ?></span></div></div>
        </div>

        <div class="lt-card mb-4">
            <div class="table-responsive">
                <table class="table an-table">
                    <caption class="sr-only"><?= e($t['an_compare_title']) ?></caption>
                    <thead>
                    <tr>
                        <th scope="col"><?= e($t['an_col_analysis']) ?></th>
                        <th scope="col"><a class="lt-link" href="index.php?page=analyse_bilan&amp;id=<?= $a->getId() ?>"><?= e(anDate($a->getDateBilan())) ?></a></th>
                        <th scope="col"><a class="lt-link" href="index.php?page=analyse_bilan&amp;id=<?= $b->getId() ?>"><?= e(anDate($b->getDateBilan())) ?></a></th>
                        <th scope="col"><?= e($t['an_col_change']) ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): $ref = $row['new'] ?? $row['old']; ?>
                        <tr>
                            <th scope="row"><?= e(AnalyseController::displayName($ref, $t)) ?><br><span class="an-muted"><?= e(anRange($ref->getRefMin(), $ref->getRefMax())) ?> <?= e($ref->getUnite()) ?></span></th>
                            <td><?php if ($row['old']): ?><?= e(anNum($row['old']->getValeur())) ?> <?= e($row['old']->getUnite()) ?><br><?= anChip($row['old']->getStatut(), $t) ?><?php else: ?><span class="an-muted"><?= e($t['an_not_measured']) ?></span><?php endif; ?></td>
                            <td><?php if ($row['new']): ?><strong><?= e(anNum($row['new']->getValeur())) ?></strong> <?= e($row['new']->getUnite()) ?><br><?= anChip($row['new']->getStatut(), $t) ?><?php else: ?><span class="an-muted"><?= e($t['an_not_measured']) ?></span><?php endif; ?></td>
                            <td><?= $row['evo'] ? anEvo($row['evo'], $t) : '<span class="an-muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <p class="an-disclaimer"><?= e($t['an_disclaimer']) ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/analyses.js')) ?>"></script>
</body>
</html>
