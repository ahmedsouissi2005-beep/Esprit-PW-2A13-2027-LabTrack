<?php
/**
 * views/partials/dossier_fields.php
 * Champs de l'ESSENTIEL du dossier (partagés par le frontoffice et le backoffice).
 * Variables : $t, $old (valeurs actuelles)
 */
?>
<fieldset class="dm-fieldset">
    <legend><?= e($t['dm_sec_identity']) ?></legend>
    <div class="row">
        <div class="col-md-6 form-group mb-3">
            <label for="groupe_sanguin"><?= e($t['dm_groupe']) ?></label>
            <select id="groupe_sanguin" name="groupe_sanguin" class="form-control">
                <option value=""><?= e($t['dm_unknown']) ?></option>
                <?php foreach (DossierController::GROUPES as $g): ?>
                    <option value="<?= e($g) ?>" <?= $old['groupe_sanguin'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="date_naissance"><?= e($t['dm_naissance']) ?></label>
            <input type="date" id="date_naissance" name="date_naissance" class="form-control" data-rule="date"
                   max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-120 years')) ?>" value="<?= e($old['date_naissance']) ?>">
        </div>
    </div>
</fieldset>

<fieldset class="dm-fieldset">
    <legend><?= e($t['dm_sec_health']) ?></legend>
    <div class="form-group mb-3">
        <label for="allergies"><?= e($t['dm_allergies']) ?></label>
        <textarea id="allergies" name="allergies" rows="2" class="form-control" maxlength="500"
                  placeholder="<?= e($t['dm_allergies_ph']) ?>"><?= e($old['allergies']) ?></textarea>
        <small class="form-text text-muted"><?= e($t['dm_none_hint']) ?></small>
    </div>
    <div class="form-group mb-3">
        <label for="maladies_chroniques"><?= e($t['dm_chroniques']) ?></label>
        <textarea id="maladies_chroniques" name="maladies_chroniques" rows="2" class="form-control" maxlength="500"
                  placeholder="<?= e($t['dm_chroniques_ph']) ?>"><?= e($old['maladies_chroniques']) ?></textarea>
    </div>
</fieldset>

<fieldset class="dm-fieldset">
    <legend><?= e($t['dm_sec_contact']) ?></legend>
    <div class="row">
        <div class="col-md-6 form-group mb-3">
            <label for="contact_urgence_nom"><?= e($t['dm_contact_nom']) ?></label>
            <input type="text" id="contact_urgence_nom" name="contact_urgence_nom" class="form-control" maxlength="100"
                   data-rule="name" data-pair="contact_urgence_tel" value="<?= e($old['contact_urgence_nom']) ?>">
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="contact_urgence_tel"><?= e($t['dm_contact_tel']) ?></label>
            <input type="text" id="contact_urgence_tel" name="contact_urgence_tel" class="form-control" maxlength="16" inputmode="tel"
                   data-rule="phone" data-pair="contact_urgence_nom" placeholder="98 123 456" value="<?= e($old['contact_urgence_tel']) ?>">
            <small class="form-text text-muted"><?= e($t['dm_contact_hint']) ?></small>
        </div>
    </div>
</fieldset>
