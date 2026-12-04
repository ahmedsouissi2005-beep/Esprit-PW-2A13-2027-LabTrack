<?php
/**
 * views/front/infos.php
 * Liste des articles de santé fiables : recherche, filtres, pagination.
 * Variables : $pageTitle, $currentPage, $articles, $filters, $total, $page, $pages,
 *             $unread, $bannerAlerts, $favCount, $flash,
 *             $profile (['topics' => [catégorie => raisons], 'hasRecord' => bool]) : vue « Pour vous »
 *             $owners, $owner : moi et les proches que je gère (articles « Pour vous » de qui ?)
 */
$activeTab = 'infos';
// Adresse de la liste en gardant les filtres (seules les valeurs utiles sont écrites)
$url = function (array $over = []) use ($filters): string {
    $q = array_merge([
        'page' => 'infos', 'q' => $filters['q'], 'categorie' => $filters['categorie'],
        'source' => $filters['source'], 'all' => $filters['all'] ? 1 : '', 'vue' => $filters['vue'],
        'owner' => $filters['owner'],
    ], $over);
    return 'index.php?' . http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null && $v !== false));
};
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/front/css/infos.css')) ?>">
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
                    <span class="text-white"><?= $t['inf_kicker'] ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= $t['inf_title'] ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?php require __DIR__ . '/includes/info_tabs.php'; ?>

        <!-- Alertes non lues (les 2 plus récentes) -->
        <?php foreach ($bannerAlerts as $al): /** @var AlerteModel $al */ ?>
            <div class="inf-banner" role="status">
                <i class="icofont-<?= $al->getType() === 'article' ? 'newspaper' : ($al->getType() === 'depistage' ? 'stethoscope-alt' : 'megaphone') ?>"></i>
                <div>
                    <strong><?= e($al->getTitre()) ?></strong>
                    <p><?= e($al->getMessage()) ?> <a class="lt-link" href="index.php?page=info_alerts"><?= $t['inf_see_alerts'] ?></a></p>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Pour vous (d'après son dossier et ses résultats) / tous les articles -->
        <div class="inf-views" role="group" aria-label="<?= e($t['inf_pv_switch']) ?>">
            <a href="<?= e($url(['vue' => 'pour_vous', 'p' => '', 'categorie' => ''])) ?>" class="<?= $filters['vue'] === 'pour_vous' ? 'active' : '' ?>"
               <?= $filters['vue'] === 'pour_vous' ? 'aria-current="page"' : '' ?>><i class="icofont-heart-beat"></i><?= e($t['inf_tab_for_you']) ?></a>
            <a href="<?= e($url(['vue' => 'tous', 'p' => ''])) ?>" class="<?= $filters['vue'] === 'tous' ? 'active' : '' ?>"
               <?= $filters['vue'] === 'tous' ? 'aria-current="page"' : '' ?>><i class="icofont-newspaper"></i><?= e($t['inf_tab_all']) ?></a>
        </div>

        <?php if ($filters['vue'] === 'pour_vous' && count($owners) > 1): ?>
            <!-- Gestionnaire / aidant : articles choisis pour un proche, d'après le dossier de ce proche -->
            <div class="inf-owner" role="group" aria-label="<?= e($t['inf_pv_owner']) ?>">
                <span class="inf-owner-label"><?= e($t['inf_pv_owner']) ?></span>
                <?php foreach ($owners as $o): ?>
                    <a href="<?= e($url(['owner' => $o['self'] ? '' : $o['key'], 'p' => ''])) ?>" class="<?= $o['key'] === $owner['key'] ? 'active' : '' ?>"
                       <?= $o['key'] === $owner['key'] ? 'aria-current="true"' : '' ?>><?= e($o['self'] ? $t['inf_pv_owner_me'] : $o['label']) ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php $sfx = $owner['self'] ? '' : '_other'; ?>
        <?php if ($filters['vue'] === 'pour_vous'): ?>
            <?php if (!empty($profile['topics'])): ?>
                <div class="inf-foryou">
                    <h2><i class="icofont-heart-beat mr-1"></i><?= e(sprintf($t['inf_pv_title' . $sfx], $owner['label'])) ?></h2>
                    <p class="mb-2"><?= e(sprintf($t['inf_pv_intro' . $sfx], $owner['label'])) ?></p>
                    <ul class="inf-foryou-list">
                        <?php foreach ($profile['topics'] as $cat => $reasons): ?>
                            <li><span class="inf-foryou-cat"><?= e($t['cat_' . $cat]) ?></span>
                                <span class="inf-foryou-why"><?= e(implode(' · ', array_slice($reasons, 0, 3))) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="inf-foryou-private mb-0"><i class="icofont-lock mr-1"></i><?= e($t['inf_pv_private' . $sfx]) ?></p>
                </div>
            <?php else: ?>
                <div class="inf-foryou is-empty">
                    <h2><i class="icofont-heart-beat mr-1"></i><?= e(sprintf($t['inf_pv_empty_title' . $sfx], $owner['label'])) ?></h2>
                    <p class="mb-3"><?= e(sprintf($profile['hasRecord'] ? $t['inf_pv_empty_record' . $sfx] : $t['inf_pv_empty_norecord' . $sfx], $owner['label'])) ?></p>
                    <a class="btn btn-main btn-round-full btn-sm" href="index.php?page=<?= $profile['hasRecord'] ? 'dossier' : 'dossier_edit' ?>&amp;owner=<?= e($owner['key']) ?>"><?= e($t['inf_pv_complete_btn' . $sfx]) ?></a>
                    <a class="lt-link ml-2" href="<?= e($url(['vue' => 'tous', 'p' => ''])) ?>"><?= e($t['inf_tab_all']) ?></a>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Recherche et filtres : formulaire GET (le serveur utilise des requêtes préparées) -->
        <form class="inf-filters" method="GET" action="index.php" role="search">
            <input type="hidden" name="page" value="infos">
            <?php if ($filters['all']): ?><input type="hidden" name="all" value="1"><?php endif; ?>
            <input type="hidden" name="vue" value="<?= e($filters['vue']) ?>">
            <?php if ($filters['owner'] !== ''): ?><input type="hidden" name="owner" value="<?= e($filters['owner']) ?>"><?php endif; ?>
            <div class="form-row">
                <div class="col-lg-4 mb-2">
                    <label for="fq"><?= $t['inf_search'] ?></label>
                    <input type="search" id="fq" name="q" class="form-control" maxlength="100" value="<?= e($filters['q']) ?>" placeholder="<?= e($t['inf_search_ph']) ?>">
                </div>
                <div class="col-lg-3 col-md-6 mb-2">
                    <label for="fc"><?= $t['f_categorie'] ?></label>
                    <select id="fc" name="categorie" class="form-control">
                        <option value=""><?= $t['inf_all_categories'] ?></option>
                        <?php foreach (InfoController::CATEGORIES as $c): ?>
                            <option value="<?= $c ?>" <?= $filters['categorie'] === $c ? 'selected' : '' ?>><?= $t['cat_' . $c] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-6 mb-2">
                    <label for="fs"><?= $t['f_source'] ?></label>
                    <select id="fs" name="source" class="form-control">
                        <option value=""><?= $t['inf_all_sources'] ?></option>
                        <?php foreach (InfoController::SOURCES as $s): ?>
                            <option value="<?= $s ?>" <?= $filters['source'] === $s ? 'selected' : '' ?>><?= $t['src_' . $s] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 mb-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-main btn-round-full btn-block"><?= $t['btn_search'] ?></button>
                </div>
            </div>
        </form>

        <div class="inf-meta">
            <span><?= (int) $total ?> <?= $t['inf_results'] ?></span>
            <span>
                <?php if ($filters['all']): ?>
                    <a class="lt-link" href="<?= e($url(['all' => '', 'p' => ''])) ?>"><?= $t['inf_only_my_lang'] ?></a>
                <?php else: ?>
                    <a class="lt-link" href="<?= e($url(['all' => 1, 'p' => ''])) ?>"><?= $t['inf_all_langs'] ?></a>
                <?php endif; ?>
                <?php if ($filters['q'] !== '' || $filters['categorie'] !== '' || $filters['source'] !== ''): ?>
                    · <a class="lt-link" href="index.php?page=infos&amp;vue=<?= e($filters['vue']) ?><?= $filters['all'] ? '&amp;all=1' : '' ?>"><?= $t['btn_reset'] ?></a>
                <?php endif; ?>
            </span>
        </div>

        <?php if (empty($articles) && !($filters['vue'] === 'pour_vous' && empty($profile['topics']))): ?>
            <div class="inf-empty"><i class="icofont-search-document"></i><?= $filters['vue'] === 'pour_vous' ? $t['inf_pv_no_articles'] : $t['inf_no_articles'] ?></div>
        <?php elseif (empty($articles)): ?>
        <?php else: ?>
            <div class="row">
                <?php foreach ($articles as $article): $back = 'infos'; $p = $page; include __DIR__ . '/includes/info_card.php'; endforeach; ?>
            </div>

            <?php if ($pages > 1): ?>
                <ul class="inf-pager" aria-label="Pagination">
                    <li><?php if ($page > 1): ?><a href="<?= e($url(['p' => $page - 1])) ?>" rel="prev">&laquo;</a><?php else: ?><span class="disabled">&laquo;</span><?php endif; ?></li>
                    <?php for ($i = 1; $i <= $pages; $i++): ?>
                        <li><?php if ($i === $page): ?><span class="current" aria-current="page"><?= $i ?></span><?php else: ?><a href="<?= e($url(['p' => $i])) ?>"><?= $i ?></a><?php endif; ?></li>
                    <?php endfor; ?>
                    <li><?php if ($page < $pages): ?><a href="<?= e($url(['p' => $page + 1])) ?>" rel="next">&raquo;</a><?php else: ?><span class="disabled">&raquo;</span><?php endif; ?></li>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <p class="inf-note"><i class="icofont-info-circle mr-1"></i><?= $t['inf_disclaimer'] ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
