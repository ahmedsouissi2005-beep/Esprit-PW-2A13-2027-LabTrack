<?php
/**
 * views/partials/dossier_entry_fields.php
 * Champs d'UNE entrée (partagés par le frontoffice et le backoffice).
 * Les blocs data-types ne s'affichent que pour les types concernés (assets/js/dossier.js) ;
 * le serveur ignore de toute façon les champs qui ne concernent pas le type choisi.
 * Variables : $t, $old
 */
$faces = dmFaces();
?>
<div class="form-group mb-3">
    <label for="type"><?= e($t['dm_f_type']) ?></label>
    <select id="type" name="type" class="form-control" required data-type-select>
        <?php // R11 : pas d'analyse à la main (sauf pour corriger une analyse existante)
        $typeList = !empty($analysisMode) ? ['analyse'] : array_values(array_diff(DossierController::TYPES, ['analyse']));
        foreach ($typeList as $ty): ?>
            <option value="<?= e($ty) ?>" <?= $old['type'] === $ty ? 'selected' : '' ?>><?= e($t['dm_type_' . $ty]) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="row">
    <div class="col-md-8 form-group mb-3" data-types="analyse medicament symptome alimentation sport visite note">
        <label for="titre"><?= e($t['dm_f_titre']) ?></label>
        <input type="text" id="titre" name="titre" class="form-control" required minlength="2" maxlength="120"
               data-rule="titre" value="<?= e($old['titre']) ?>" placeholder="<?= e($t['dm_f_titre_ph']) ?>">
    </div>
    <div class="col-md-4 form-group mb-3">
        <label for="date_entree"><?= e($t['dm_f_date']) ?></label>
        <input type="date" id="date_entree" name="date_entree" class="form-control" required data-rule="date"
               max="<?= date('Y-m-d') ?>" min="1900-01-01" value="<?= e($old['date_entree']) ?>">
    </div>
</div>

<!-- Analyse : valeur, unité et plage normale -->
<div data-types="analyse">
    <div class="row">
        <div class="col-md-6 form-group mb-3">
            <label for="valeur_a"><?= e($t['dm_f_valeur']) ?></label>
            <input type="text" id="valeur_a" name="valeur_analyse" class="form-control" required inputmode="decimal"
                   data-rule="number" data-min="0" data-max="9999999" value="<?= $old['type'] === 'analyse' ? e($old['valeur']) : '' ?>">
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="unite"><?= e($t['dm_f_unite']) ?></label>
            <input type="text" id="unite" name="unite" class="form-control" required maxlength="20"
                   placeholder="g/L, mmol/L, %…" value="<?= $old['type'] === 'analyse' ? e($old['unite']) : '' ?>">
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="ref_min"><?= e($t['dm_f_ref_min']) ?></label>
            <input type="text" id="ref_min" name="ref_min" class="form-control" inputmode="decimal"
                   data-rule="number" data-min="0" data-max="9999999" data-refpair="ref_max" value="<?= e($old['ref_min']) ?>">
        </div>
        <div class="col-md-6 form-group mb-3">
            <label for="ref_max"><?= e($t['dm_f_ref_max']) ?></label>
            <input type="text" id="ref_max" name="ref_max" class="form-control" inputmode="decimal"
                   data-rule="number" data-min="0" data-max="9999999" data-refpair="ref_min" value="<?= e($old['ref_max']) ?>">
        </div>
    </div>
    <p class="form-text text-muted mb-3"><?= e($t['dm_f_ref_hint']) ?></p>
</div>

<!-- Sommeil (heures) -->
<div data-types="sommeil" class="form-group mb-3">
    <label for="valeur_s"><?= e($t['dm_f_hours']) ?></label>
    <input type="text" id="valeur_s" name="valeur_sommeil" class="form-control" required inputmode="decimal"
           data-rule="number" data-min="0.5" data-max="24" value="<?= $old['type'] === 'sommeil' ? e($old['valeur']) : '' ?>">
</div>

<!-- Sport (minutes) -->
<div data-types="sport" class="form-group mb-3">
    <label for="valeur_p"><?= e($t['dm_f_minutes']) ?></label>
    <input type="text" id="valeur_p" name="valeur_sport" class="form-control" required inputmode="numeric"
           data-rule="number" data-min="1" data-max="600" value="<?= $old['type'] === 'sport' ? e($old['valeur']) : '' ?>">
</div>

<!-- Symptôme : échelle de visages -->
<div data-types="symptome" class="form-group mb-3">
    <span class="dm-label" id="intensiteLabel"><?= e($t['dm_f_intensite']) ?></span>
    <div class="dm-faces" role="radiogroup" aria-labelledby="intensiteLabel" data-radio-required>
        <?php foreach ($faces as $n => $face): ?>
            <label class="dm-face-choice">
                <input type="radio" name="intensite" value="<?= $n ?>" <?= $old['intensite'] === (string) $n ? 'checked' : '' ?>>
                <span class="dm-face-big" aria-hidden="true"><?= $face ?></span>
                <span class="dm-face-text"><?= e($t['dm_int_' . $n]) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
</div>

<!-- Médicament : fin du traitement -->
<div data-types="medicament" class="form-group mb-3">
    <label for="date_fin"><?= e($t['dm_f_date_fin']) ?></label>
    <input type="date" id="date_fin" name="date_fin" class="form-control" data-rule="date" data-after="date_entree"
           min="1900-01-01" value="<?= e($old['date_fin']) ?>">
    <small class="form-text text-muted"><?= e($t['dm_f_date_fin_hint']) ?></small>
</div>

<div class="form-group mb-3">
    <label for="notes" data-notes-label="<?= e($t['dm_f_notes']) ?>" data-notes-label-med="<?= e($t['dm_f_notes_med']) ?>"><?= e($t['dm_f_notes']) ?></label>
    <textarea id="notes" name="notes" rows="3" class="form-control" maxlength="1000"><?= e($old['notes']) ?></textarea>
</div>
