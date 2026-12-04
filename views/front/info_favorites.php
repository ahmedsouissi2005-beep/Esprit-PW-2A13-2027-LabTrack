<?php
/**
 * views/front/info_favorites.php
 * Mes articles favoris.
 * Variables : $pageTitle, $currentPage, $articles, $unread, $favCount, $flash
 */
$activeTab = 'info_favorites';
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
                    <span class="text-white"><?= $t['inf_title'] ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= $t['inf_tab_favorites'] ?></h1>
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

        <?php if (empty($articles)): ?>
            <div class="inf-empty">
                <i class="icofont-star"></i>
                <p><?= $t['inf_fav_empty'] ?></p>
                <a class="btn btn-main btn-round-full" href="index.php?page=infos"><?= $t['inf_browse'] ?></a>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach ($articles as $article): $back = 'info_favorites'; $p = 1; include __DIR__ . '/includes/info_card.php'; endforeach; ?>
            </div>
        <?php endif; ?>

        <p class="inf-note"><i class="icofont-info-circle mr-1"></i><?= $t['inf_disclaimer'] ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
