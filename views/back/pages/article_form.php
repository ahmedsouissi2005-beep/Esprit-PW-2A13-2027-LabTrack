<?php
/**
 * views/back/pages/article_form.php
 * Ajout (sans id) ou modification (avec id) d'un article de santé.
 * Variables : $heading, $editing, $target (ArticleModel|null), $old, $errors
 */
$action = 'index.php?page=admin_article_form' . ($editing ? '&id=' . $target->getId() : '');
?>
<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li><a href="index.php?page=admin_articles"><?= $t['adm_articles'] ?></a></li><li aria-current="page"><?= e($heading) ?></li></ol></nav>
        <h1 class="page-title"><?= e($heading) ?></h1>
        <p class="page-sub"><?= $t['adm_article_form_sub'] ?></p>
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
              data-msg-url="<?= e($t['err_art_url']) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <fieldset class="form-section">
                <legend><?= $t['adm_section_content'] ?></legend>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="titre"><?= $t['f_titre'] ?></label>
                        <input type="text" id="titre" name="titre" class="form-control" maxlength="200" data-required data-min="5" data-max="200" value="<?= e($old['titre']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="resume"><?= $t['f_resume'] ?></label>
                        <textarea id="resume" name="resume" class="form-control" rows="3" maxlength="300" data-required data-min="10" data-max="300"><?= e($old['resume']) ?></textarea>
                        <div class="form-text"><?= $t['f_resume_hint'] ?></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="contenu"><?= $t['f_contenu'] ?></label>
                        <textarea id="contenu" name="contenu" class="form-control" rows="12" data-required data-min="50"><?= e($old['contenu']) ?></textarea>
                        <div class="form-text"><?= $t['f_contenu_hint'] ?></div>
                    </div>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend><?= $t['adm_section_source'] ?></legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="categorie"><?= $t['f_categorie'] ?></label>
                        <select id="categorie" name="categorie" class="form-select">
                            <?php foreach (InfoController::CATEGORIES as $c): ?>
                                <option value="<?= $c ?>" <?= $old['categorie'] === $c ? 'selected' : '' ?>><?= $t['cat_' . $c] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="source"><?= $t['f_source'] ?></label>
                        <select id="source" name="source" class="form-select">
                            <?php foreach (InfoController::SOURCES as $s): ?>
                                <option value="<?= $s ?>" <?= $old['source'] === $s ? 'selected' : '' ?>><?= $t['src_' . $s] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="langue"><?= $t['f_langue'] ?></label>
                        <select id="langue" name="langue" class="form-select">
                            <?php foreach (AuthController::LANGUES as $code): ?>
                                <option value="<?= $code ?>" <?= $old['langue'] === $code ? 'selected' : '' ?>><?= $t['lang_' . $code] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="source_url"><?= $t['f_source_url'] ?></label>
                        <input type="text" id="source_url" name="source_url" class="form-control" maxlength="255" inputmode="url" data-required data-rule="url" placeholder="https://www.who.int/..." value="<?= e($old['source_url']) ?>">
                        <div class="form-text"><?= $t['f_source_url_hint'] ?></div>
                    </div>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend><?= $t['adm_section_publish'] ?></legend>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="publie" name="publie" value="1" <?= !empty($old['publie']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="publie"><?= $t['f_published'] ?></label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="notify" name="notify" value="1" <?= !empty($old['notify']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="notify"><?= $t['f_notify'] ?></label>
                    <div class="form-text"><?= $t['f_notify_hint'] ?></div>
                </div>
            </fieldset>

            <div class="form-actions">
                <a class="btn btn-outline-secondary" href="index.php?page=admin_articles"><?= $t['btn_cancel'] ?></a>
                <button type="submit" class="btn btn-primary"><?= $editing ? $t['btn_save'] : $t['adm_btn_create'] ?></button>
            </div>
        </form>
    </div>
</section>
