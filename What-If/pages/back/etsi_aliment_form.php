<?php
/**
 * What-If/pages/back/etsi_aliment_form.php
 * CRUD du backoffice "Et si…" : ajouter (sans id) ou modifier (avec id) un aliment du catalogue.
 * Règles (vérifiées en PHP, et en JavaScript pour les formats) : catégorie existante, nom français
 * obligatoire et unique, valeurs pour 100 g avec P + G + L <= 100 g et calories cohérentes avec
 * les macros (4 / 4 / 9 kcal par gramme, à 20 % près).
 * Variables : $heading, $aliment (AlimentModel|null), $categories (CategorieModel[]), $old, $errors
 */
$editing = $aliment !== null;
$action = 'index.php?page=admin_etsi_aliment' . ($editing ? '&id=' . $aliment->getId() : '');
$numberField = function (string $field, int $max, bool $decimal) use ($old, $t): string {
    return '<label class="form-label" for="' . $field . '">' . $t['etsi_a_f_' . $field] . ' <small class="text-muted">(' . ($field === 'kcal' ? 'kcal' : 'g') . ')</small></label>'
        . '<input type="number" id="' . $field . '" name="' . $field . '" class="form-control" required data-rule="number" data-min="0" data-max="' . $max . '"'
        . ($decimal ? ' data-decimal step="0.1"' : ' step="1"') . ' min="0" max="' . $max . '" inputmode="decimal" value="' . e($old[$field]) . '">';
};
?>
<link rel="stylesheet" href="<?= e(asset('What-If/assets/css/what-if-admin.css')) ?>">
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_etsi#aliments"><?= $t['mod_etsi'] ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $t['etsi_a_food_sub'] ?></p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<section class="panel">
    <div class="panel-body">
        <form method="POST" action="<?= e($action) ?>" <?= validationAttrs($t) ?>>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <fieldset class="form-section">
                <legend><?= $t['etsi_a_general'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="categorie_id"><?= $t['etsi_a_f_categorie_id'] ?></label>
                        <select id="categorie_id" name="categorie_id" class="form-select" required>
                            <option value=""><?= $t['etsi_a_choose'] ?></option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c->getId() ?>" <?= (string) $c->getId() === (string) $old['categorie_id'] ? 'selected' : '' ?>><?= e($c->getNom($lang)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php foreach (['fr' => 'ltr', 'ar' => 'rtl', 'en' => 'ltr'] as $l => $d): ?>
                        <div class="col-md-<?= $l === 'fr' ? '8' : '6' ?>">
                            <label class="form-label" for="nom_<?= $l ?>"><?= $t['etsi_a_f_nom'] ?> (<?= $t['lang_' . $l] ?>)<?= $l === 'fr' ? '' : ' <small class="text-muted">(' . $t['rap_optional'] . ')</small>' ?></label>
                            <input type="text" id="nom_<?= $l ?>" name="nom_<?= $l ?>" class="form-control" dir="<?= $d ?>" lang="<?= $l ?>"
                                   data-rule="label" maxlength="80" <?= $l === 'fr' ? 'required' : '' ?> value="<?= e($old['nom_' . $l]) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend><?= $t['etsi_a_nutrition'] ?></legend>
                <div class="row g-3">
                    <div class="col-6 col-md-3"><?= $numberField('kcal', 900, false) ?></div>
                    <div class="col-6 col-md-3"><?= $numberField('proteines', 100, true) ?></div>
                    <div class="col-6 col-md-3"><?= $numberField('glucides', 100, true) ?></div>
                    <div class="col-6 col-md-3"><?= $numberField('lipides', 100, true) ?></div>
                </div>
                <p class="form-text mt-2"><?= $t['etsi_a_nutrition_help'] ?></p>
            </fieldset>

            <fieldset class="form-section">
                <legend><?= $t['etsi_a_usage'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="portion"><?= $t['etsi_a_f_portion'] ?> <small class="text-muted">(<?= $t['rap_optional'] ?>)</small></label>
                        <input type="text" id="portion" name="portion" class="form-control" data-rule="label" maxlength="60" value="<?= e($old['portion']) ?>" placeholder="<?= e($t['etsi_a_portion_ph']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="allergenes"><?= $t['etsi_a_f_allergenes'] ?> <small class="text-muted">(<?= $t['rap_optional'] ?>)</small></label>
                        <input type="text" id="allergenes" name="allergenes" class="form-control" data-rule="label" maxlength="120" value="<?= e($old['allergenes']) ?>" placeholder="<?= e($t['etsi_a_allergens_ph']) ?>">
                        <div class="form-text"><?= $t['etsi_a_allergens_help'] ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="local" name="local" value="1" <?= $old['local'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="local"><?= $t['etsi_a_f_local'] ?></label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="actif" name="actif" value="1" <?= $old['actif'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="actif"><?= $t['etsi_a_f_actif'] ?></label>
                        </div>
                    </div>
                </div>
            </fieldset>

            <div class="form-actions">
                <a class="btn btn-outline-secondary" href="index.php?page=admin_etsi#aliments"><?= $t['btn_cancel'] ?></a>
                <button type="submit" class="btn btn-primary"><?= $editing ? $t['btn_save'] : $t['btn_create'] ?></button>
            </div>
        </form>
    </div>
</section>
