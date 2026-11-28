<?php
/**
 * views/front/dossier_entry_form.php
 * Ajouter ou modifier UNE entrée du dossier (formulaire adaptatif selon le type).
 * Variables : $pageTitle, $currentPage, $user, $editing, $old, $errors, $action, $cancelUrl
 */
require_once __DIR__ . '/../dossier_helpers.php';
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
                    <span class="text-white"><?= e($t['mod_dossier']) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($editing ? $t['dm_entry_edit'] : $t['dm_entry_add']) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section dm-page">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="lt-card">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger" role="alert">
                            <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form class="appoinment-form" method="POST" action="<?= e($action) ?>" <?= dmValidationAttrs($t) ?>>
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <?php require __DIR__ . '/../partials/dossier_entry_fields.php'; ?>
                        <div class="dm-form-actions">
                            <a class="btn btn-outline-secondary btn-round-full" href="<?= e($cancelUrl) ?>"><?= e($t['btn_cancel']) ?></a>
                            <button type="submit" class="btn btn-main btn-round-full"><?= e($t['btn_save']) ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/dossier.js')) ?>"></script>
</body>
</html>
