<?php
/**
 * What-If/pages/back/etsi_categorie_form.php
 * CRUD du backoffice "Et si…" : ajouter (sans id) ou modifier (avec id) une catégorie d'aliments.
 * Le nom français est obligatoire et unique ; l'arabe et l'anglais reprennent le français s'ils sont vides.
 * Variables : $heading, $categorie (CategorieModel|null), $old, $errors
 */
$editing = $categorie !== null;
$action = 'index.php?page=admin_etsi_categorie' . ($editing ? '&id=' . $categorie->getId() : '');
?>
<link rel="stylesheet" href="<?= e(asset('What-If/assets/css/what-if-admin.css')) ?>">
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_etsi#catalogue"><?= $t['mod_etsi'] ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $editing ? sprintf($t['etsi_a_cat_sub_edit'], $categorie->getNbAliments()) : $t['etsi_a_cat_sub'] ?></p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<section class="panel">
    <div class="panel-body">
        <!-- novalidate : form-validation.js affiche les erreurs ; CoachAdminController revérifie tout -->
        <form method="POST" action="<?= e($action) ?>" <?= validationAttrs($t) ?>>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <fieldset class="form-section">
                <legend><?= $t['etsi_a_f_nom'] ?></legend>
                <div class="row g-3">
                    <?php foreach (['fr' => 'ltr', 'ar' => 'rtl', 'en' => 'ltr'] as $l => $d): ?>
                        <div class="col-md-4">
                            <label class="form-label" for="nom_<?= $l ?>"><?= $t['lang_' . $l] ?><?= $l === 'fr' ? '' : ' <small class="text-muted">(' . $t['rap_optional'] . ')</small>' ?></label>
                            <input type="text" id="nom_<?= $l ?>" name="nom_<?= $l ?>" class="form-control" dir="<?= $d ?>" lang="<?= $l ?>"
                                   data-rule="label" maxlength="60" <?= $l === 'fr' ? 'required' : '' ?> value="<?= e($old['nom_' . $l]) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="form-text mt-2"><?= $t['etsi_a_fallback_help'] ?></p>
            </fieldset>
            <fieldset class="form-section">
                <legend><?= $t['etsi_a_f_role'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="role"><?= $t['etsi_a_f_role'] ?></label>
                        <select id="role" name="role" class="form-select" required>
                            <?php foreach (CategorieModel::ROLES as $r): ?>
                                <option value="<?= $r ?>" <?= $old['role'] === $r ? 'selected' : '' ?>><?= $t['etsi_a_role_' . $r] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end"><p class="form-text mb-2"><?= $t['etsi_a_role_help'] ?></p></div>
                </div>
            </fieldset>
            <div class="form-actions">
                <a class="btn btn-outline-secondary" href="index.php?page=admin_etsi#catalogue"><?= $t['btn_cancel'] ?></a>
                <button type="submit" class="btn btn-primary"><?= $editing ? $t['btn_save'] : $t['btn_create'] ?></button>
            </div>
        </form>
    </div>
</section>
