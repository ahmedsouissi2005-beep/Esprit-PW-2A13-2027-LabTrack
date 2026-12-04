<?php
/**
 * views/front/info_alerts.php
 * Mes alertes santé : nouvel article, campagne, dépistage.
 * Variables : $pageTitle, $currentPage, $alerts, $all, $unread, $favCount, $flash
 */
$activeTab = 'info_alerts';
$icons = ['article' => 'newspaper', 'campagne' => 'megaphone', 'depistage' => 'stethoscope-alt'];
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
                    <h1 class="text-capitalize mb-5 text-lg"><?= $t['inf_alerts_title'] ?></h1>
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

        <div class="inf-meta">
            <span><?= $unread ?> <?= $t['inf_unread'] ?></span>
            <span>
                <?php if ($unread > 0): ?>
                    <form class="d-inline" method="POST" action="index.php?page=info_alert_read">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="alerte_id" value="all">
                        <?php if ($all): ?><input type="hidden" name="all" value="1"><?php endif; ?> ?></button>
                    </form> ·
                <?php endif; ?>
                <?php if ($all): ?>
                    <a class="lt-link" href="index.php?page=info_alerts"><?= $t['inf_only_my_lang'] ?></a>
                <?php else: ?>
                    <a class="lt-link" href="index.php?page=info_alerts&amp;all=1"><?= $t['inf_all_langs'] ?></a>
                <?php endif; ?>
            </span>
        </div>

        <?php if (empty($alerts)): ?>
            <div class="inf-empty"><i class="icofont-bell"></i><?= $t['inf_alerts_empty'] ?></div>
        <?php endif; ?>

        <?php foreach ($alerts as $al): /** @var AlerteModel $al */ ?>
            <div class="inf-alert t-<?= e($al->getType()) ?> <?= $al->isLue() ? '' : 'is-new' ?>">
                <div class="inf-alert-icon"><i class="icofont-<?= $icons[$al->getType()] ?? 'bell' ?>"></i></div>
                <div class="inf-alert-body">
                    <h3>
                        <?= e($al->getTitre()) ?>
                        <?php if (!$al->isLue()): ?><span class="inf-new-tag"><?= $t['inf_new'] ?></span><?php endif; ?>
                    </h3>
                    <p><?= e($al->getMessage()) ?></p>
                    <div class="inf-alert-meta">
                        <span class="inf-badge"><?= $t['alert_type_' . $al->getType()] ?? '' ?></span>
                        <?php if ($al->getDateFin() !== null): ?>
                            <span><i class="icofont-ui-calendar mr-1"></i><?= $t['inf_until'] ?> <?= e($al->getDateFin()) ?></span>
                        <?php endif; ?>
                        <?php if ($al->getArticleId()): ?>
                            <a class="lt-link" href="index.php?page=info_article&amp;id=<?= $al->getArticleId() ?>"><?= $t['inf_see_article'] ?></a>
                        <?php endif; ?>
                        <?php if (!$al->isLue()): ?>
                            <form method="POST" action="index.php?page=info_alert_read">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="alerte_id" value="<?= $al->getId() ?>">
                                <?php if ($all): ?><input type="hidden" name="all" value="1"><?php endif; ?>
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $t['inf_mark_read'] ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <p class="inf-note"><i class="icofont-info-circle mr-1"></i><?= $t['inf_disclaimer'] ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
