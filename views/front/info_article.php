<?php
/**
 * views/front/info_article.php
 * Détail d'un article : contenu, source officielle vérifiable, favori, articles proches.
 * Variables : $pageTitle, $currentPage, $article (ArticleModel), $related (ArticleModel[]), $flash,
 *             $aiExplain (explication IA dans ma langue ou null), $aiEnabled, $aiLeft, $aiError
 */
/** @var ArticleModel $article */
$sourceUrl = InfoController::safeUrl($article->getSourceUrl());
// le contenu est du texte brut : on échappe tout, puis on découpe en paragraphes
$paragraphs = preg_split('/\R{2,}/', trim($article->getContenu())) ?: [];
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
                    <span class="text-white"><?= $t['src_' . $article->getSource()] ?? '' ?> · <?= $t['cat_' . $article->getCategorie()] ?? '' ?></span>
                    <h1 class="mb-5 text-lg"><?= $t['inf_title'] ?></h1>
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

        <p><a class="lt-link" href="index.php?page=infos">&larr; <?= $t['inf_back_list'] ?></a></p>

        <div class="row">
            <div class="col-lg-8 mb-4">
                <div class="inf-article">
                    <?php if (!$article->isPublie()): ?>
                        <div class="inf-draft"><?= $t['inf_draft_preview'] ?></div>
                    <?php endif; ?>

                    <div class="inf-badges">
                        <span class="inf-badge src-<?= e($article->getSource()) ?>"><?= $t['src_' . $article->getSource()] ?? '' ?></span>
                        <span class="inf-badge"><?= $t['cat_' . $article->getCategorie()] ?? '' ?></span>
                        <span class="inf-badge"><?= e(strtoupper($article->getLangue())) ?></span>
                    </div>
                    <h2 class="title-color mb-2"><?= e($article->getTitre()) ?></h2>
                    <p class="inf-note-date"><i class="icofont-ui-calendar mr-1"></i><?= $t['inf_published_on'] ?> <?= e(substr($article->getCreatedAt(), 0, 10)) ?></p>
                    <p class="inf-lead"><?= e($article->getResume()) ?></p>

                    <div class="inf-body">
                        <?php foreach ($paragraphs as $para): ?>
                            <p><?= nl2br(e($para)) ?></p>
                        <?php endforeach; ?>
                    </div>

                    <!-- Explication simple par l'IA (une par article et par langue, partagée) -->
                    <div id="ai"></div>
                    <?php if ($aiExplain !== null): ?>
                        <link rel="stylesheet" href="<?= e(asset('assets/css/ai.css')) ?>">
                        <section class="lt-card lt-ai-card inf-ai-explain mb-4" aria-labelledby="infAiTitle">
                            <h3 class="lt-ai-title" id="infAiTitle"><span class="lt-ai-badge">IA</span> <?= e($t['inf_ai_result_title']) ?></h3>
                            <p><?= nl2br(e((string) $aiExplain['explication'])) ?></p>
                            <?php if (!empty($aiExplain['points'])): ?>
                                <strong><?= e($t['inf_ai_points']) ?></strong>
                                <ul class="mb-2">
                                    <?php foreach ($aiExplain['points'] as $pt): ?><li><?= e((string) $pt) ?></li><?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if (($aiExplain['medecin'] ?? '') !== ''): ?>
                                <p class="mb-2"><i class="icofont-doctor mr-1" aria-hidden="true"></i><?= e((string) $aiExplain['medecin']) ?></p>
                            <?php endif; ?>
                            <p class="lt-ai-disclaimer mb-0"><?= e($t['ai_disclaimer']) ?> <?= e($t['inf_ai_source_first']) ?></p>
                        </section>
                    <?php elseif ($aiEnabled): ?>
                        <?php if (!empty($aiError)): ?><div class="alert alert-danger"><?= e($aiError) ?></div><?php endif; ?>
                        <?php $aiCard = [
                            'id' => 'infAi', 'action' => 'index.php?page=info_ai', 'hidden' => ['article_id' => $article->getId()],
                            'title' => $t['inf_ai_title'], 'help' => $t['inf_ai_help'],
                            'button' => $t['inf_ai_btn'], 'busy' => $t['inf_ai_busy'], 'consent' => $t['inf_ai_consent'], 'left' => $aiLeft,
                        ]; require __DIR__ . '/../partials/ai_card.php'; ?>
                    <?php endif; ?>

                    <!-- Source officielle : le patient peut vérifier lui-même -->
                    <div class="inf-source">
                        <div>
                            <strong><?= $t['inf_source'] ?> : <?= $t['src_' . $article->getSource()] ?? '' ?></strong>
                            <small><?= $t['inf_source_hint'] ?></small>
                        </div>
                        <a class="btn btn-main btn-round-full btn-sm" href="<?= e($sourceUrl) ?>" target="_blank" rel="noopener noreferrer"><i class="icofont-external-link mr-1"></i><?= $t['inf_open_source'] ?></a>
                    </div>

                    <div class="mt-4">
                        <form method="POST" action="index.php?page=info_favorite" class="d-inline">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="article_id" value="<?= $article->getId() ?>">
                            <input type="hidden" name="back" value="info_article">
                            <button type="submit" class="inf-fav <?= $article->isFavori() ? 'is-fav' : '' ?>" aria-pressed="<?= $article->isFavori() ? 'true' : 'false' ?>">
                                <i class="icofont-star"></i><?= $article->isFavori() ? $t['inf_fav_remove'] : $t['inf_fav_add'] ?>
                            </button>
                        </form>
                    </div>

                    <p class="inf-note"><i class="icofont-info-circle mr-1"></i><?= $t['inf_disclaimer'] ?></p>
                </div>
            </div>

            <div class="col-lg-4">
                <?php if (!empty($related)): ?>
                    <div class="lt-card">
                        <h4 class="title-color mb-3"><?= $t['inf_related'] ?></h4>
                        <ul class="inf-related">
                            <?php foreach ($related as $r): ?>
                                <li><a class="lt-link" href="index.php?page=info_article&amp;id=<?= $r->getId() ?>"><?= e($r->getTitre()) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
