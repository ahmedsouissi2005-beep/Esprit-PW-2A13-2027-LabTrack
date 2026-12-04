<?php
/**
 * views/back/pages/alert_form.php
 * Ajout (sans id) ou modification (avec id) d'une alerte santé.
 * Variables : $heading, $editing, $old, $errors, $articleChoices
 */
$action = 'index.php?page=admin_alert_form' . ($editing ? '&id=' . (int) ($_GET['id'] ?? 0) : '');
?>
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_alerts"><?= $t['adm_alerts'] ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $t['adm_alert_form_sub'] ?></p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-body">
        <form method="POST" action="<?= e($action) ?>" novalidate data-info-validate
              data-msg-required="<?= e($t['err_field_required']) ?>"
              data-msg-min="<?= e($t['err_min_length']) ?>"
              data-msg-max="<?= e($t['err_max_length']) ?>"
              data-msg-dates-order="<?= e($t['err_alert_dates_order']) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <fieldset class="form-section">
                <legend><?= $t['adm_section_message'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="type"><?= $t['f_type'] ?></label>
                        <select id="type" name="type" class="form-select">
                            <?php foreach (InfoController::TYPES as $ty): ?>
                                <option value="<?= $ty ?>" <?= $old['type'] === $ty ? 'selected' : '' ?>><?= $t['alert_type_' . $ty] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="langue"><?= $t['f_langue'] ?></label>
                        <select id="langue" name="langue" class="form-select">
                            <?php foreach (AuthController::LANGUES as $code): ?>
                                <option value="<?= $code ?>" <?= $old['langue'] === $code ? 'selected' : '' ?>><?= $t['lang_' . $code] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="public"><?= $t['adm_alert_public'] ?></label>
                        <select id="public" name="public" class="form-select">
                            <?php foreach (InfoController::PUBLICS as $pub): ?>
                                <option value="<?= $pub ?>" <?= ($old['public'] ?? 'tous') === $pub ? 'selected' : '' ?>><?= $t['adm_public_' . $pub] ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= $t['adm_alert_public_help'] ?></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="titre"><?= $t['f_titre'] ?></label>
                        <input type="text" id="titre" name="titre" class="form-control" maxlength="150" data-required data-min="3" data-max="150" value="<?= e($old['titre']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="message"><?= $t['f_message'] ?></label>
                        <textarea id="message" name="message" class="form-control" rows="4" maxlength="500" data-required data-min="10" data-max="500"><?= e($old['message']) ?></textarea>
                    </div>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend><?= $t['adm_section_display'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="date_debut"><?= $t['f_date_start'] ?></label>
                        <input type="date" id="date_debut" name="date_debut" class="form-control" value="<?= e($old['date_debut']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="date_fin"><?= $t['f_date_end'] ?></label>
                        <input type="date" id="date_fin" name="date_fin" class="form-control" data-rule="date-end" value="<?= e($old['date_fin']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="article_id"><?= $t['f_linked_article'] ?></label>
                        <select id="article_id" name="article_id" class="form-select">
                            <option value="0"><?= $t['f_none'] ?></option>
                            <?php foreach ($articleChoices as $ac): ?>
                                <option value="<?= (int) $ac['id'] ?>" <?= (int) $old['article_id'] === (int) $ac['id'] ? 'selected' : '' ?>><?= e($ac['titre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="active" name="active" value="1" <?= !empty($old['active']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="active"><?= $t['f_active'] ?></label>
                            <div class="form-text"><?= $t['f_active_hint'] ?></div>
                        </div>
                    </div>
                </div>
            </fieldset>

            <div class="form-actions">
                <a class="btn btn-outline-secondary" href="index.php?page=admin_alerts"><?= $t['btn_cancel'] ?></a>
                <button type="submit" class="btn btn-primary"><?= $editing ? $t['btn_save'] : $t['adm_btn_create'] ?></button>
            </div>
        </form>
    </div>
</section>
