<?php
/**
 * views/back/pages/family_member_form.php
 * Backoffice - Espace famille : modification d'un membre.
 * Compte LabTrack : lien familial et rôle. Profil à charge : nom, lien familial et date de naissance.
 * Variables : $heading, $family (FamilleModel), $member (MembreModel), $old, $errors
 */
$action = 'index.php?page=admin_family_member_form&id=' . $family->getId() . '&member=' . $member->getId();
$dependent = $member->isDependent();
?>
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_families"><?= $t['fam_admin_title'] ?></a></li><li><a href="index.php?page=admin_family&amp;id=<?= $family->getId() ?>"><?= e($family->getNom()) ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $dependent ? $t['fam_admin_member_sub_dependent'] : $t['fam_admin_member_sub_account'] ?></p>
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
                <form method="POST" action="<?= e($action) ?>" <?= validationAttrs($t) ?>>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <fieldset class="form-section">
                        <legend><?= $dependent ? $t['fam_dependent'] : $t['fam_admin_account'] ?></legend>
                        <div class="row g-3">
                            <?php if ($dependent): ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="nom"><?= $t['nom'] ?></label>
                                    <input type="text" id="nom" name="nom" class="form-control" required data-rule="nom" maxlength="100" value="<?= e($old['nom']) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="date_naissance"><?= $t['fam_birth'] ?></label>
                                    <input type="date" id="date_naissance" name="date_naissance" class="form-control" required data-rule="past-date" max="<?= date('Y-m-d') ?>" value="<?= e($old['date_naissance']) ?>">
                                </div>
                            <?php else: ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="nom-ro"><?= $t['nom'] ?></label>
                                    <input type="text" id="nom-ro" class="form-control" value="<?= e($member->getNom()) ?>" readonly>
                                    <div class="form-text"><?= $t['fam_admin_name_account'] ?></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="role"><?= $t['role'] ?></label>
                                    <select id="role" name="role" class="form-select" required>
                                        <?php foreach (FamilyController::ROLES as $r): ?>
                                            <option value="<?= $r ?>" <?= $old['role'] === $r ? 'selected' : '' ?>><?= $t['fam_role_' . $r] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text"><?= $member->getRole() === 'manager' ? $t['fam_admin_role_help_manager'] : $t['fam_admin_role_help'] ?></div>
                                </div>
                            <?php endif; ?>
                            <div class="col-md-6">
                                <label class="form-label" for="relation"><?= $t['fam_relation'] ?></label>
                                <select id="relation" name="relation" class="form-select" required>
                                    <?php foreach (FamilyController::RELATIONS as $rel): ?>
                                        <option value="<?= $rel ?>" <?= $old['relation'] === $rel ? 'selected' : '' ?>><?= $t['fam_rel_' . $rel] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                    <div class="form-actions">
                        <a class="btn btn-light" href="index.php?page=admin_family&amp;id=<?= $family->getId() ?>"><?= $t['btn_cancel'] ?></a>
                        <button type="submit" class="btn btn-primary"><?= $t['btn_save'] ?></button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <div class="alert alert-info"><?= $t['fam_admin_privacy'] ?></div>
    </div>
</div>
