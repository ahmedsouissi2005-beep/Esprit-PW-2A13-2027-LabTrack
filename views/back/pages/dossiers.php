<?php
/**
 * views/back/pages/dossiers.php
 * Backoffice : liste des dossiers médicaux (jointure patient + entrées), recherche et filtres.
 * Variables : $rows, $totalDossiers, $totalEntries, $outOfRange, $query, $groupe, $abnormal, $flash
 */
require_once __DIR__ . '/../../dossier_helpers.php';
?>
<link rel="stylesheet" href="assets/css/dossier.css">
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e($t[$flash['message']] ?? '') ?></div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard']) ?></a></li><li aria-current="page"><?= e($t['mod_dossier']) ?></li></ol></nav>
        <h1 class="page-title"><?= e($t['dm_admin_title']) ?></h1>
        <p class="page-sub"><?= count($rows) ?> <?= e($t['results_count']) ?> · <?= e($t['dm_admin_sub']) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="index.php?page=admin_dossier_form">+ <?= e($t['dm_admin_add']) ?></a>
    </div>
</div>

<!-- Données de santé : rappel de confidentialité (règle à fixer par l'équipe) -->
<div class="alert alert-info"><?= e($t['dm_admin_privacy']) ?></div>

<section class="kpi-grid mb-4" aria-label="Key figures">
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg></span><span class="kpi-label"><?= e($t['dm_kpi_dossiers']) ?></span></div>
        <p class="kpi-value"><?= (int) $totalDossiers ?></p>
        <p class="kpi-note"><?= e($t['dm_kpi_dossiers_note']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></span><span class="kpi-label"><?= e($t['dm_kpi_entries']) ?></span></div>
        <p class="kpi-value"><?= (int) $totalEntries ?></p>
        <p class="kpi-note"><?= e($t['dm_kpi_entries_note']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10.3 3.9-8.5 14.7A2 2 0 0 0 3.5 21.6h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg></span><span class="kpi-label"><?= e($t['dm_kpi_abnormal']) ?></span></div>
        <p class="kpi-value"><?= (int) $outOfRange ?></p>
        <p class="kpi-note"><?= e($t['dm_kpi_abnormal_note']) ?></p>
    </div>
</section>

<section class="panel" aria-labelledby="dirTitle">
    <div class="panel-head panel-head-flush">
        <h2 class="panel-title visually-hidden" id="dirTitle"><?= e($t['dm_admin_title']) ?></h2>
        <!-- Recherche côté serveur (GET) : requête préparée avec LIKE -->
        <form class="filter-bar" role="search" method="get" action="index.php">
            <input type="hidden" name="page" value="admin_dossiers">
            <div class="filter-search">
                <label for="fSearch" class="visually-hidden"><?= e($t['search_users']) ?></label>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input id="fSearch" type="search" name="q" class="form-control" value="<?= e($query) ?>" placeholder="<?= e($t['search_users']) ?>" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="fGroupe"><?= e($t['dm_groupe']) ?></label>
                <select id="fGroupe" name="groupe" class="form-select">
                    <option value=""><?= e($t['dm_all_groups']) ?></option>
                    <?php foreach (DossierController::GROUPES as $g): ?>
                        <option value="<?= e($g) ?>" <?= $groupe === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="fAbn"><?= e($t['dm_status']) ?></label>
                <select id="fAbn" name="abnormal" class="form-select">
                    <option value=""><?= e($t['dm_all_dossiers']) ?></option>
                    <option value="1" <?= $abnormal ? 'selected' : '' ?>><?= e($t['dm_only_abnormal']) ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= e($t['btn_search']) ?></button>
            <a class="btn btn-link btn-clear" href="index.php?page=admin_dossiers"><?= e($t['btn_reset']) ?></a>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table-data table-stack">
            <caption class="visually-hidden"><?= e($t['dm_admin_title']) ?></caption>
            <thead>
            <tr>
                <th scope="col"><?= e($t['dm_col_patient']) ?></th>
                <th scope="col"><?= e($t['dm_groupe']) ?></th>
                <th scope="col"><?= e($t['dm_col_age']) ?></th>
                <th scope="col"><?= e($t['dm_col_entries']) ?></th>
                <th scope="col"><?= e($t['dm_col_last']) ?></th>
                <th scope="col"><?= e($t['dm_col_abnormal']) ?></th>
                <th scope="col"><?= e($t['col_actions']) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="7" class="text-center py-4"><?= e($t['no_results']) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r):
                $age = DossierController::age($r['date_naissance']); ?>
                <tr>
                    <td class="cell-main" data-label="<?= e($t['dm_col_patient']) ?>">
                        <div class="person">
                            <?= adminAvatar((int) $r['user_id'], (string) $r['patient_nom'], $r['patient_avatar'], 'av-' . (((int) $r['user_id'] % 5) + 1)) ?>
                            <div>
                                <a class="person-name" href="index.php?page=admin_dossier&amp;id=<?= (int) $r['id'] ?>"><?= e($r['patient_nom']) ?></a><?php if (!empty($r['membre_id'])): ?> <span class="status status-info"><?= e($t['dm_dependent_badge']) ?></span><?php endif; ?>
                                <span class="person-meta"><?= e($r['patient_email']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td data-label="<?= e($t['dm_groupe']) ?>"><?= $r['groupe_sanguin'] !== null ? e($r['groupe_sanguin']) : '—' ?></td>
                    <td data-label="<?= e($t['dm_col_age']) ?>"><?= $age !== null ? $age : '—' ?></td>
                    <td data-label="<?= e($t['dm_col_entries']) ?>"><?= (int) $r['nb_entrees'] ?></td>
                    <td data-label="<?= e($t['dm_col_last']) ?>"><?= $r['derniere_entree'] ? e(dmDate($r['derniere_entree'])) : '—' ?></td>
                    <td data-label="<?= e($t['dm_col_abnormal']) ?>">
                        <?php if ((int) $r['nb_hors_normes'] > 0): ?>
                            <span class="status status-warning">▲ <?= (int) $r['nb_hors_normes'] ?></span>
                        <?php else: ?>
                            <span class="status status-success">✓ 0</span>
                        <?php endif; ?>
                    </td>
                    <td class="cell-actions">
                        <div class="lt-actions">
                            <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_dossier&amp;id=<?= (int) $r['id'] ?>"><?= e($t['dm_view']) ?></a>
                            <a class="btn btn-sm btn-outline-secondary" href="index.php?page=admin_dossier_form&amp;id=<?= (int) $r['id'] ?>"><?= e($t['btn_edit']) ?></a>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_dossier_delete"
                                  data-confirm="<?= e($t['dm_confirm_delete_dossier_admin']) ?> <?= e($r['patient_nom']) ?> ?">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><?= e($t['btn_delete']) ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (($pages ?? 1) > 1): $qs = fn(int $n): string => http_build_query(array_filter(['page' => 'admin_dossiers', 'q' => $query, 'groupe' => $groupe, 'abnormal' => $abnormal ? '1' : '', 'p' => $n], fn($v) => $v !== '' && $v !== null)); ?>
        <!-- Pagination : 20 dossiers par page -->
        <nav class="d-flex justify-content-between align-items-center p-3" aria-label="pagination">
            <span class="text-muted small"><?= e(sprintf($t['dm_pager'], $page, $pages, $resultCount)) ?></span>
            <span>
                <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-primary" href="index.php?<?= e($qs($page - 1)) ?>">‹</a><?php endif; ?>
                <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-primary" href="index.php?<?= e($qs($page + 1)) ?>">›</a><?php endif; ?>
            </span>
        </nav>
    <?php endif; ?>
</section>
