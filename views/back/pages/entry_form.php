<?php
/**
 * views/back/pages/entry_form.php
 * Backoffice : ajout ou modification d'une entrée d'un dossier.
 * Variables : $heading, $editing, $dossier, $patient, $old, $errors, $action, $cancelUrl
 */
require_once __DIR__ . '/../../dossier_helpers.php';
?>
<link rel="stylesheet" href="assets/css/dossier.css">
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= e($t['admin_dashboard']) ?></a></li><li><a href="index.php?page=admin_dossiers"><?= e($t['mod_dossier']) ?></a></li><li><a href="<?= e($cancelUrl) ?>"><?= e($patient ? $patient->getNom() : '—') ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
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
                    <?php require __DIR__ . '/../../partials/dossier_entry_fields.php'; ?>
                    <div class="form-actions">
                        <a class="btn btn-outline-secondary" href="<?= e($cancelUrl) ?>"><?= e($t['btn_cancel']) ?></a>
                        <button type="submit" class="btn btn-primary"><?= e($editing ? $t['btn_save'] : $t['btn_create_entry']) ?></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>
