<?php
/**
 * views/back/pages/family_form.php
 * Backoffice - Espace famille : ajout d'une famille (sans id) ou modification (avec id).
 * Ajout : nom + e-mail du compte patient gestionnaire. Modification : nom + gestionnaire parmi les comptes membres.
 * Variables : $heading, $family (FamilleModel|null), $accounts (MembreModel[]), $old, $errors
 */
$editing = $family !== null;
$action = 'index.php?page=admin_family_form' . ($editing ? '&id=' . $family->getId() : '');
?>
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_families"><?= $t['fam_admin_title'] ?></a></li><?php if ($editing): ?><li><a href="index.php?page=admin_family&amp;id=<?= $family->getId() ?>"><?= e($family->getNom()) ?></a></li><?php endif; ?><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $editing ? $t['fam_admin_edit_sub'] : $t['fam_admin_add_sub'] ?></p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-xl-8">
        <section class="panel">
            <div class="panel-body">
                <!-- novalidate : form-validation.js affiche les erreurs sous chaque champ ; le serveur revérifie tout -->
                <form method="POST" action="<?= e($action) ?>" <?= validationAttrs($t) ?>>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <fieldset class="form-section">
                        <legend><?= $t['fam_admin_section_family'] ?></legend>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="nom"><?= $t['fam_name'] ?></label>
                                <input type="text" id="nom" name="nom" class="form-control" required data-rule="famille" maxlength="60" value="<?= e($old['nom']) ?>">
                            </div>
                            <div class="col-md-6">
                                <?php if ($editing): ?>
                                    <label class="form-label" for="manager"><?= $t['fam_role_manager'] ?></label>
                                    <select id="manager" name="manager" class="form-select" required>
                                        <?php foreach ($accounts as $m): /** @var MembreModel $m */ ?>
                                            <option value="<?= $m->getId() ?>" <?= $old['manager'] === (string) $m->getId() ? 'selected' : '' ?>><?= e($m->getNom()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text"><?= $t['fam_admin_manager_help'] ?></div>
                                <?php else: ?>
                                    <label class="form-label" for="email"><?= $t['fam_admin_manager_email'] ?></label>
                                    <input type="email" id="email" name="email" class="form-control" required data-rule="email" maxlength="150" value="<?= e($old['email']) ?>">
                                    <div class="form-text"><?= $t['fam_admin_manager_email_help'] ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </fieldset>
                    <div class="form-actions">
                        <a class="btn btn-light" href="index.php?page=<?= $editing ? 'admin_family&amp;id=' . $family->getId() : 'admin_families' ?>"><?= $t['btn_cancel'] ?></a>
                        <button type="submit" class="btn btn-primary"><?= $editing ? $t['btn_save'] : $t['fam_admin_btn_create'] ?></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <div class="alert alert-info"><?= $t['fam_admin_privacy'] ?></div>
    </div>
</div>
