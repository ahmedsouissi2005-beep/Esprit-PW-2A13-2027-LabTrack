<?php
/**
 * views/front/includes/info_card.php
 * Carte d'un article (liste et favoris). Un seul bouton : ajouter / retirer des favoris (POST + CSRF).
 * Variables : $article (ArticleModel), $t, $csrfToken, $back ('infos' | 'info_favorites'), $p (page courante)
 */
/** @var ArticleModel $article */
?>
<div class="col-lg-4 col-md-6 mb-4">
    <article class="inf-card src-<?= e($article->getSource()) ?>">
        <div class="inf-badges">
            <span class="inf-badge src-<?= e($article->getSource()) ?>"><?= $t['src_' . $article->getSource()] ?? '' ?></span>
            <span class="inf-badge"><?= $t['cat_' . $article->getCategorie()] ?? '' ?></span>
            <span class="inf-badge"><?= e(strtoupper($article->getLangue())) ?></span>
        </div>
        <h3><a href="index.php?page=info_article&amp;id=<?= $article->getId() ?>"><?= e($article->getTitre()) ?></a></h3>
        <p class="inf-resume"><?= e($article->getResume()) ?></p>
        <div class="inf-card-foot">
            <span><i class="icofont-ui-calendar mr-1"></i><?= e(substr($article->getCreatedAt(), 0, 10)) ?></span>
            <form method="POST" action="index.php?page=info_favorite">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="article_id" value="<?= $article->getId() ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <input type="hidden" name="p" value="<?= (int) ($p ?? 1) ?>">
                <?php foreach (['q', 'categorie', 'source'] as $fk): if (($filters[$fk] ?? '') !== ''): ?>
                    <input type="hidden" name="<?= $fk ?>" value="<?= e((string) $filters[$fk]) ?>">
                <?php endif; endforeach; ?>
                <?php if (!empty($filters['all'])): ?><input type="hidden" name="all" value="1"><?php endif; ?>
                <?php if (!empty($filters['vue'])): ?><input type="hidden" name="vue" value="<?= e($filters['vue']) ?>"><?php endif; ?>
                <?php if (!empty($filters['owner'])): ?><input type="hidden" name="owner" value="<?= e($filters['owner']) ?>"><?php endif; ?>
                <button type="submit" class="inf-fav <?= $article->isFavori() ? 'is-fav' : '' ?>"
                        aria-pressed="<?= $article->isFavori() ? 'true' : 'false' ?>">
                    <i class="icofont-star"></i><?= $article->isFavori() ? $t['inf_fav_remove'] : $t['inf_fav_add'] ?>
                </button>
            </form>
        </div>
    </article>
</div>
