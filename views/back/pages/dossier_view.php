<?php
/**
 * views/back/pages/dossier_view.php
 * Backoffice : consultation d'un dossier (Essentiel + entrées) avec CRUD des entrées.
 * Variables : $dossier, $patient (UserModel|null), $entries, $counts, $typeFilter, $flash
 * Le code personnel du patient n'est volontairement pas affiché.
 */
require_once __DIR__ . '/../../dossier_helpers.php';
$age = DossierController::age($dossier->getDateNaissance());
$patientName = $patient ? $patient->getNom() : ($dependentName ?? '—');   // compte, ou profil à charge
?>
<link rel="stylesheet" href="assets/css/dossier.css">
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e($t[$flash['message']] ?? '') ?></div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard']) ?></a></li><li><a href="index.php?page=admin_dossiers"><?= e($t['mod_dossier']) ?></a></li><li aria-current="page"><?= e($patientName) ?></li></ol></nav>
        <h1 class="page-title"><?= e($patientName) ?></h1>
        <p class="page-sub"><?= $patient ? e($patient->getEmail()) : '' ?><?= $age !== null ? ' · ' . $age . ' ' . e($t['dm_years']) : '' ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline-secondary" href="index.php?page=admin_dossier_form&amp;id=<?= $dossier->getId() ?>"><?= e($t['dm_edit_dossier']) ?></a>
        <a class="btn btn-primary" href="index.php?page=admin_entry_form&amp;dossier_id=<?= $dossier->getId() ?>">+ <?= e($t['dm_add']) ?></a>
        <?php if (DossierController::manualAnalysisAllowed()): ?>
            <a class="btn btn-outline-primary" href="index.php?page=admin_entry_form&amp;dossier_id=<?= $dossier->getId() ?>&amp;type=analyse">+ <?= e($t['dm_analysis_add']) ?></a>
        <?php endif; ?>
    </div>
</div>

<!-- Données de santé : chaque accès de l'admin est enregistré et visible par le patient -->
<div class="alert alert-info"><?= e($t['dm_admin_privacy']) ?></div>
<?php if (!empty($accessLog)): ?>
    <details class="panel mb-3 p-3">
        <summary><?= e($t['dm_access_title']) ?> (<?= count($accessLog) ?>)</summary>
        <ul class="mb-0 mt-2">
            <?php foreach ($accessLog as $a): ?>
                <li><?= e(substr($a['created_at'], 0, 16)) ?> · <?= e($a['admin_nom'] ?? $t['dm_access_admin']) ?> <?= e($t[['view' => 'dm_access_view', 'edit' => 'dm_access_edit', 'create' => 'dm_access_create', 'entry' => 'dm_access_entry'][$a['action']] ?? 'dm_access_view']) ?></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>

<div class="row g-3">
    <div class="col-xl-4">
        <section class="panel" aria-labelledby="essTitle">
            <div class="panel-head"><h2 class="panel-title" id="essTitle"><?= e($t['dm_essential']) ?></h2></div>
            <div class="panel-body">
                <dl class="lt-details">
                    <dt><?= e($t['dm_groupe']) ?></dt><dd><?= $dossier->getGroupeSanguin() !== null ? e($dossier->getGroupeSanguin()) : '—' ?></dd>
                    <dt><?= e($t['dm_naissance']) ?></dt><dd><?= $dossier->getDateNaissance() !== null ? e(dmDate($dossier->getDateNaissance())) : '—' ?></dd>
                    <dt><?= e($t['dm_allergies']) ?></dt><dd><?= $dossier->getAllergies() !== null ? e($dossier->getAllergies()) : '—' ?></dd>
                    <dt><?= e($t['dm_chroniques']) ?></dt><dd><?= $dossier->getMaladiesChroniques() !== null ? e($dossier->getMaladiesChroniques()) : '—' ?></dd>
                    <dt><?= e($t['dm_contact']) ?></dt><dd><?= $dossier->getContactNom() !== null ? e($dossier->getContactNom()) . ' · ' . e(dmPhone($dossier->getContactTel())) : '—' ?></dd>
                    <dt><?= e($t['dm_updated']) ?></dt><dd><?= e(substr($dossier->getUpdatedAt(), 0, 16)) ?></dd>
                </dl>
            </div>
        </section>
    </div>

    <div class="col-xl-8">
        <section class="panel" aria-labelledby="entTitle">
            <div class="panel-head panel-head-flush">
                <h2 class="panel-title" id="entTitle"><?= e($t['dm_timeline_title']) ?> (<?= count($entries) ?>)</h2>
                <form class="filter-bar" method="get" action="index.php">
                    <input type="hidden" name="page" value="admin_dossier">
                    <input type="hidden" name="id" value="<?= $dossier->getId() ?>">
                    <div class="filter-field">
                        <label for="fType"><?= e($t['dm_f_type']) ?></label>
                        <select id="fType" name="type" class="form-select">
                            <option value=""><?= e($t['dm_all_types']) ?></option>
                            <?php foreach (DossierController::TYPES as $ty): ?>
                                <option value="<?= e($ty) ?>" <?= $typeFilter === $ty ? 'selected' : '' ?>><?= e($t['dm_type_' . $ty]) ?> (<?= (int) ($counts[$ty] ?? 0) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= e($t['dm_filter']) ?></button>
                </form>
            </div>
            <div class="table-wrap">
                <table class="table-data table-stack">
                    <caption class="visually-hidden"><?= e($t['dm_timeline_title']) ?></caption>
                    <thead>
                    <tr>
                        <th scope="col"><?= e($t['dm_f_date']) ?></th>
                        <th scope="col"><?= e($t['dm_f_type']) ?></th>
                        <th scope="col"><?= e($t['dm_f_titre']) ?></th>
                        <th scope="col"><?= e($t['dm_col_detail']) ?></th>
                        <th scope="col"><?= e($t['col_actions']) ?></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($entries)): ?>
                        <tr><td colspan="5" class="text-center py-4"><?= e($t['dm_empty_timeline']) ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($entries as $en): ?>
                        <tr>
                            <td data-label="<?= e($t['dm_f_date']) ?>"><?= e(dmDate($en->getDateEntree())) ?></td>
                            <td data-label="<?= e($t['dm_f_type']) ?>"><?= e($t['dm_type_' . $en->getType()]) ?></td>
                            <td class="cell-main" data-label="<?= e($t['dm_f_titre']) ?>"><?= e($en->getTitre()) ?></td>
                            <td data-label="<?= e($t['dm_col_detail']) ?>"><?= dmEntrySummary($en, $t) ?></td>
                            <td class="cell-actions">
                                <div class="lt-actions">
                                    <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_entry_form&amp;id=<?= $en->getId() ?>"><?= e($t['btn_edit']) ?></a>
                                    <form class="lt-inline-form" method="POST" action="index.php?page=admin_entry_delete" data-confirm="<?= e($t['dm_confirm_delete_entry']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= $en->getId() ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><?= e($t['btn_delete']) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
