<?php
/**
 * views/back/pages/articles.php
 * Gestion des articles de santé : recherche, filtres, modification, suppression.
 * Variables : $articles (ArticleModel[]), $query, $categorie, $statut, $flash
 */
?>
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
        <?= e(str_replace('%d', (string) ($flash['n'] ?? ''), $t[$flash['message']] ?? '')) ?>
        <?php if (!empty($flash['detail'])): ?><br><small><?= e($flash['detail']) ?></small><?php endif; ?>
    </div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li aria-current="page"><?= $t['adm_articles'] ?></li></ol></nav>
        <h1 class="page-title"><?= $t['adm_articles'] ?></h1>
        <p class="page-sub"><?= count($articles) ?> <?= $t['results_count'] ?> · <?= $t['adm_articles_sub'] ?></p>
        <p class="page-sub mb-0">
            <?= e($lastImport > 0 ? sprintf($t['adm_import_last'], date('d/m/Y H:i', $lastImport)) : $t['adm_import_never']) ?>
            <?php if ($importEvery > 0): ?> · <?= e(sprintf($t['adm_import_next'], date('d/m/Y', ($lastImport ?: time()) + $importEvery * 3600))) ?><?php endif; ?>
            <?php if ($drafts > 0): ?> · <a href="index.php?page=admin_articles&amp;statut=brouillon"><?= e(sprintf($t['adm_import_drafts'], $drafts)) ?></a><?php endif; ?>
        </p>
    </div>
    <div class="page-actions">
        <form method="POST" action="index.php?page=admin_article_import" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <button type="submit" class="btn btn-outline-secondary"><?= $t['adm_import_btn'] ?></button>
        </form>
        <a class="btn btn-outline-secondary" href="index.php?page=admin_alerts"><?= $t['adm_alerts'] ?></a>
        <a class="btn btn-primary" href="index.php?page=admin_article_form">+ <?= $t['adm_add_article'] ?></a>
    </div>
</div>

<section class="panel" aria-labelledby="artTitle">
    <div class="panel-head panel-head-flush">
        <h2 class="panel-title visually-hidden" id="artTitle"><?= $t['adm_articles'] ?></h2>
        <form class="filter-bar" role="search" method="get" action="index.php">
            <input type="hidden" name="page" value="admin_articles">
            <div class="filter-search">
                <label for="fSearch" class="visually-hidden"><?= $t['inf_search'] ?></label>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input id="fSearch" type="search" name="q" class="form-control" value="<?= e($query) ?>" placeholder="<?= e($t['inf_search_ph']) ?>" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="fCat"><?= $t['f_categorie'] ?></label>
                <select id="fCat" name="categorie" class="form-select">
                    <option value=""><?= $t['inf_all_categories'] ?></option>
                    <?php foreach (InfoController::CATEGORIES as $c): ?>
                        <option value="<?= $c ?>" <?= $categorie === $c ? 'selected' : '' ?>><?= $t['cat_' . $c] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="fSta"><?= $t['col_status'] ?></label>
                <select id="fSta" name="statut" class="form-select">
                    <option value=""><?= $t['adm_all_status'] ?></option>
                    <option value="publie" <?= $statut === 'publie' ? 'selected' : '' ?>><?= $t['status_published'] ?></option>
                    <option value="brouillon" <?= $statut === 'brouillon' ? 'selected' : '' ?>><?= $t['status_draft'] ?></option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= $t['btn_search'] ?></button>
            <a class="btn btn-link btn-clear" href="index.php?page=admin_articles"><?= $t['btn_reset'] ?></a>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table-data table-stack">
            <caption class="visually-hidden"><?= $t['adm_articles'] ?></caption>
            <thead>
            <tr>
                <th scope="col"><?= $t['col_title'] ?></th>
                <th scope="col"><?= $t['f_categorie'] ?></th>
                <th scope="col"><?= $t['f_source'] ?></th>
                <th scope="col"><?= $t['language'] ?></th>
                <th scope="col"><?= $t['col_status'] ?></th>
                <th scope="col"><?= $t['col_created'] ?></th>
                <th scope="col"><?= $t['col_actions'] ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($articles)): ?>
                <tr><td colspan="7" class="text-center py-4"><?= $t['no_results'] ?></td></tr>
            <?php endif; ?>
            <?php foreach ($articles as $a): /** @var ArticleModel $a */ ?>
                <tr>
                    <td class="cell-main" data-label="<?= $t['col_title'] ?>">
                        <span class="person-name"><?= e($a->getTitre()) ?></span>
                        <span class="person-meta">#<?= $a->getId() ?></span>
                    </td>
                    <td data-label="<?= $t['f_categorie'] ?>"><?= $t['cat_' . $a->getCategorie()] ?? '' ?></td>
                    <td data-label="<?= $t['f_source'] ?>"><?= $t['src_' . $a->getSource()] ?? '' ?></td>
                    <td data-label="<?= $t['language'] ?>"><?= e(strtoupper($a->getLangue())) ?></td>
                    <td data-label="<?= $t['col_status'] ?>"><span class="status <?= $a->isPublie() ? 'status-success' : 'status-warning' ?>"><?= $a->isPublie() ? $t['status_published'] : $t['status_draft'] ?></span></td>
                    <td data-label="<?= $t['col_created'] ?>"><?= e(substr($a->getCreatedAt(), 0, 10)) ?></td>
                    <td class="cell-actions">
                        <div class="lt-actions">
                            <a class="btn btn-sm btn-outline-secondary" href="index.php?page=info_article&amp;id=<?= $a->getId() ?>"><?= $t['adm_preview'] ?></a>
                            <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_article_form&amp;id=<?= $a->getId() ?>"><?= $t['btn_edit'] ?></a>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_article_delete"
                                  data-confirm="<?= e($t['confirm_delete_article']) ?> « <?= e($a->getTitre()) ?> » ?">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="article_id" value="<?= $a->getId() ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><?= $t['btn_delete'] ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
