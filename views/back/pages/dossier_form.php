<?php
/**
 * views/back/pages/dossier_form.php
 * Backoffice : ajout (choix d'un patient sans dossier) ou modification d'un dossier.
 * Variables : $heading, $editing, $dossier, $patient, $available, $selectedUser, $old, $errors, $action
 */
require_once __DIR__ . '/../../dossier_helpers.php';
?>
<link rel="stylesheet" href="assets/css/dossier.css">
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard']) ?></a></li><li><a href="index.php?page=admin_dossiers"><?= e($t['mod_dossier']) ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <?php if ($editing && $patient): ?><p class="page-sub"><?= e($patient->getNom()) ?> · <?= e($patient->getEmail()) ?></p><?php endif; ?>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-xl-8">
        <section class="panel">
            <div class="panel-body">
                <form method="POST" action="<?= e($action) ?>" <?= dmValidationAttrs($t) ?>>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                    <?php if (!$editing): ?>
                        <fieldset class="dm-fieldset">
                            <legend><?= e($t['dm_col_patient']) ?></legend>
                            <?php if (empty($available)): ?>
                                <p class="mb-0"><?= e($t['dm_no_patient_available']) ?></p>
                            <?php else: ?>
                                <div class="form-group mb-3">
                                    <label for="user_id"><?= e($t['dm_col_patient']) ?></label>
                                    <select id="user_id" name="user_id" class="form-control" required>
                                        <option value=""><?= e($t['dm_choose_patient']) ?></option>
                                        <?php foreach ($available as $uid => $label): ?>
                                            <option value="<?= (int) $uid ?>" <?= $selectedUser === $uid ? 'selected' : '' ?>><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                        </fieldset>
                    <?php endif; ?>

                    <?php require __DIR__ . '/../../partials/dossier_fields.php'; ?>

                    <div class="form-actions">
                        <a class="btn btn-outline-secondary" href="index.php?page=admin_dossiers"><?= e($t['btn_cancel']) ?></a>
                        <button type="submit" class="btn btn-primary"><?= e($editing ? $t['btn_save'] : $t['dm_admin_add']) ?></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>
