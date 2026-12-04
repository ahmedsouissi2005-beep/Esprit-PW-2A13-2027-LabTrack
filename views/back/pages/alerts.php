<?php
/**
 * views/back/pages/alerts.php
 * Gestion des alertes santé : filtres, modification, suppression.
 * Colonne « Public » : à qui la campagne est montrée (tous, familles avec enfants, avec aînés).
 * Variables : $alerts (AlerteModel[]), $type, $statut, $flash
 */
$typeStatus = ['article' => 'status-success', 'campagne' => 'status-warning', 'depistage' => 'status-info'];
?>
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e(str_replace('%d', (string) ($flash['n'] ?? ''), $t[$flash['message']] ?? '')) ?></div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li aria-current="page"><?= $t['adm_alerts'] ?></li></ol></nav>
        <h1 class="page-title"><?= $t['adm_alerts'] ?></h1>
        <p class="page-sub"><?= count($alerts) ?> <?= $t['results_count'] ?> · <?= $t['adm_alerts_sub'] ?></p>
    </div>
    <div class="page-actions">
        <form method="POST" action="index.php?page=admin_alert_calendar" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button type="submit" class="btn btn-outline-secondary"><?= $t['adm_cal_btn'] ?></button>
        </form>
        <a class="btn btn-outline-secondary" href="index.php?page=admin_articles"><?= $t['adm_articles'] ?></a>
        <a class="btn btn-primary" href="index.php?page=admin_alert_form">+ <?= $t['adm_add_alert'] ?></a>
    </div>
</div>

<section class="panel" aria-labelledby="alTitle">
    <div class="panel-head panel-head-flush">
        <h2 class="panel-title visually-hidden" id="alTitle"><?= $t['adm_alerts'] ?></h2>
        <form class="filter-bar" role="search" method="get" action="index.php">
            <input type="hidden" name="page" value="admin_alerts">
            <div class="filter-field">
                <label for="fType"><?= $t['f_type'] ?></label>
                <select id="fType" name="type" class="form-select">
                    <option value=""><?= $t['adm_all_types'] ?></option>
                    <?php foreach (InfoController::TYPES as $ty): ?>
                        <option value="<?= $ty ?>" <?= $type === $ty ? 'selected' : '' ?>><?= $t['alert_type_' . $ty] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="fSta"><?= $t['col_status'] ?></label>
                <select id="fSta" name="statut" class="form-select">
                    <option value=""><?= $t['adm_all_status'] ?></option>
                    <option value="active" <?= $statut === 'active' ? 'selected' : '' ?>><?= $t['status_active'] ?></option>
                    <option value="inactive" <?= $statut === 'inactive' ? 'selected' : '' ?>><?= $t['status_inactive'] ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= $t['btn_search'] ?></button>
            <a class="btn btn-link btn-clear" href="index.php?page=admin_alerts"><?= $t['btn_reset'] ?></a>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table-data table-stack">
            <caption class="visually-hidden"><?= $t['adm_alerts'] ?></caption>
            <thead>
            <tr>
                <th scope="col"><?= $t['col_title'] ?></th>
                <th scope="col"><?= $t['f_type'] ?></th>
                <th scope="col"><?= $t['language'] ?></th>
                <th scope="col"><?= $t['adm_alert_public'] ?></th>
                <th scope="col"><?= $t['col_period'] ?></th>
                <th scope="col"><?= $t['col_status'] ?></th>
                <th scope="col"><?= $t['col_actions'] ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($alerts)): ?>
                <tr><td colspan="7" class="text-center py-4"><?= $t['no_results'] ?></td></tr>
            <?php endif; ?>
            <?php foreach ($alerts as $al): /** @var AlerteModel $al */ ?>
                <tr>
                    <td class="cell-main" data-label="<?= $t['col_title'] ?>">
                        <span class="person-name"><?= e($al->getTitre()) ?></span>
                        <span class="person-meta">#<?= $al->getId() ?></span>
                    </td>
                    <td data-label="<?= $t['f_type'] ?>"><span class="status <?= $typeStatus[$al->getType()] ?? 'status-neutral' ?>"><?= $t['alert_type_' . $al->getType()] ?? '' ?></span></td>
                    <td data-label="<?= $t['language'] ?>"><?= e(strtoupper($al->getLangue())) ?></td>
                    <td data-label="<?= $t['adm_alert_public'] ?>"><span class="status <?= $al->getPublic() === 'tous' ? 'status-neutral' : 'status-info' ?>"><?= $t['adm_public_' . $al->getPublic()] ?? $t['adm_public_tous'] ?></span></td>
                    <td data-label="<?= $t['col_period'] ?>">
                        <?php if ($al->getDateDebut() === null && $al->getDateFin() === null): ?>
                            <?= $t['adm_no_limit'] ?>
                        <?php else: ?>
                            <?= e($al->getDateDebut() ?? '…') ?> → <?= e($al->getDateFin() ?? '…') ?>
                        <?php endif; ?>
                    </td>
                    <td data-label="<?= $t['col_status'] ?>"><span class="status <?= $al->isActive() ? 'status-success' : 'status-neutral' ?>"><?= $al->isActive() ? $t['status_active'] : $t['status_inactive'] ?></span></td>
                    <td class="cell-actions">
                        <div class="lt-actions">
                            <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_alert_form&amp;id=<?= $al->getId() ?>"><?= $t['btn_edit'] ?></a>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_alert_delete"
                                  data-confirm="<?= e($t['confirm_delete_alert']) ?> « <?= e($al->getTitre()) ?> » ?">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="alerte_id" value="<?= $al->getId() ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><?= $t['btn_delete'] ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
