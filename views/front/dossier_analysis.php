<?php
/**
 * views/front/dossier_analysis.php
 * Évolution d'UNE analyse dans le temps : dernier résultat, tendance, graphique, tous les résultats.
 * Variables : $pageTitle, $currentPage, $user, $titre, $items (EntreeModel[] du plus ancien au plus récent),
 *             $dernier, $statut, $tendance
 */
require_once __DIR__ . '/../dossier_helpers.php';
$unit = (string) $dernier->getUnite();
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
                    <span class="text-white"><?= e($t['dm_evolution']) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($titre) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section dm-page">
    <div class="container">
        <p><a class="lt-link" href="index.php?page=dossier#analyses"><i class="icofont-long-arrow-left mr-1" aria-hidden="true"></i><?= e($t['dm_back_dossier']) ?></a></p>

        <div class="row">
            <div class="col-lg-4 mb-4">
                <div class="lt-card h-100">
                    <p class="dm-muted mb-1"><?= e($t['dm_last_result']) ?> · <?= e(dmDate($dernier->getDateEntree())) ?></p>
                    <p class="dm-big-value"><?= e(dmNum($dernier->getValeur())) ?> <small><?= e($unit) ?></small></p>
                    <p><?= dmStatusChip($statut, $t) ?> <?= dmTrend($tendance, $t) ?></p>
                    <?php if ($dernier->getRefMin() !== null && $dernier->getRefMax() !== null): ?>
                        <p class="dm-muted mb-0"><?= e($t['dm_ref']) ?> : <?= e(dmNum($dernier->getRefMin())) ?> – <?= e(dmNum($dernier->getRefMax())) ?> <?= e($unit) ?></p>
                    <?php endif; ?>
                    <p class="dm-disclaimer mt-3"><?= e($t['dm_disclaimer']) ?></p>
                </div>
            </div>
            <div class="col-lg-8 mb-4">
                <div class="lt-card h-100">
                    <h2 class="dm-h2 mb-3"><?= e($t['dm_evolution']) ?></h2>
                    <?= dmChart($items, $dernier->getRefMin(), $dernier->getRefMax(), $unit, $t) ?>
                    <?php if ($dernier->getRefMin() !== null && $dernier->getRefMax() !== null): ?>
                        <p class="dm-legend"><span class="dm-legend-band" aria-hidden="true"></span> <?= e($t['dm_normal_zone']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="lt-card">
            <h2 class="dm-h2 mb-3"><?= e($t['dm_all_results']) ?></h2>
            <div class="table-responsive">
                <table class="table dm-table">
                    <thead>
                    <tr>
                        <th scope="col"><?= e($t['dm_f_date']) ?></th>
                        <th scope="col"><?= e($t['dm_f_valeur']) ?></th>
                        <th scope="col"><?= e($t['dm_status']) ?></th>
                        <th scope="col"><span class="sr-only"><?= e($t['col_actions']) ?></span></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (array_reverse($items) as $en): ?>
                        <tr>
                            <td><?= e(dmDate($en->getDateEntree())) ?></td>
                            <td><strong><?= e(dmNum($en->getValeur())) ?></strong> <?= e((string) $en->getUnite()) ?></td>
                            <td><?= dmStatusChip(DossierController::statut($en->getValeur(), $en->getRefMin(), $en->getRefMax()), $t) ?></td>
                            <td class="text-right">
                                <a class="btn btn-sm btn-outline-secondary" href="index.php?page=dossier_entry&amp;id=<?= $en->getId() ?>"><?= e($t['btn_edit']) ?></a>
                                <form method="POST" action="index.php?page=dossier_entry_delete" class="d-inline" data-confirm="<?= e($t['dm_confirm_delete_entry']) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $en->getId() ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><?= e($t['btn_delete']) ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/dossier.js')) ?>"></script>
</body>
</html>
