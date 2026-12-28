<?php
/**
 * views/front/etsi/etsi_repas.php
 * « Voir détails » d'un repas (inclus par etsi_programme.php, une fois par repas) :
 *  1. la scène de préparation, vide ici : assets/front/js/etsi-repas.js la remplit et la joue à l'ouverture ;
 *  2. les ingrédients du repas, chacun avec sa photo (ou une icône s'il n'en a pas) ;
 *  3. le plat : portions, calories, protéines et alternative, telles qu'elles sont enregistrées dans le programme.
 * Sans JavaScript, la scène reste cachée et tout le reste est affiché.
 * Variables : $meal (repas), $kind (moment de la journée), $showKcal, $t
 */
$ingredients = RepasIngredients::duRepas($meal);
$portions = trim((string) ($meal['portions'] ?? ''));
$alternative = trim((string) ($meal['alternative'] ?? ''));
$mealKcal = $showKcal ? (int) ($meal['kcal'] ?? 0) : 0;
$mealProtein = $showKcal ? (int) ($meal['proteines_g'] ?? 0) : 0;
if (!$ingredients && $portions === '' && $alternative === '') {
    return;
}
// Petit-déjeuner et collation : préparés sur une planche ; les autres repas : à la poêle
$vessel = in_array($kind, ['matin', 'collation'], true) ? 'planche' : 'poele';
?>
<details class="lt-more"<?= $ingredients ? ' data-cook="' . $vessel . '"' : '' ?>>
    <summary><?= $t['etsi_v_details'] ?></summary>
    <?php if ($ingredients): ?>
        <div class="lt-cook" data-cook-stage data-step-ingredients="<?= e($t['etsi_v_cook_ingredients']) ?>" data-step-prepare="<?= e($t['etsi_v_cook_prepare']) ?>" data-step-ready="<?= e($t['etsi_v_cook_ready']) ?>">
            <div class="lt-cook-bar">
                <span class="lt-cook-step" data-cook-step role="status"></span>
                <button type="button" class="lt-cook-btn" data-cook-skip hidden><?= $t['etsi_v_cook_skip'] ?></button>
                <button type="button" class="lt-cook-btn" data-cook-replay hidden><i class="icofont-refresh" aria-hidden="true"></i> <?= $t['etsi_v_cook_replay'] ?></button>
            </div>
            <div class="lt-cook-scene is-<?= $vessel ?>" data-cook-scene aria-hidden="true">
                <div class="lt-cook-vessel"></div>
                <div class="lt-cook-plate"></div>
                <div class="lt-cook-food" data-cook-food></div>
                <div class="lt-cook-side" data-cook-side></div>
                <div class="lt-cook-spoon"></div>
                <div class="lt-cook-steam"><i></i><i></i><i></i></div>
            </div>
            <p class="lt-cook-note"><?= $t['etsi_v_cook_note'] ?></p>
        </div>
        <ul class="lt-ings" aria-label="<?= e($t['etsi_v_ingredients']) ?>">
            <?php foreach ($ingredients as $n => $ing): ?>
                <li class="lt-ing" data-cook-ing="<?= e($ing['type']) ?>" style="--i: <?= $n ?>">
                    <?php if ($ing['photo'] !== null): ?>
                        <img class="lt-ing-photo" src="<?= e(asset($ing['photo'])) ?>" alt="" width="320" height="320" loading="lazy" decoding="async">
                    <?php else: ?>
                        <span class="lt-ing-photo is-none" aria-hidden="true"><i class="icofont-culinary"></i></span>
                    <?php endif; ?>
                    <span class="lt-ing-name"><?= e($ing['nom']) ?></span>
                    <?php if ($ing['quantite'] !== ''): ?><small class="lt-ing-qty" dir="auto"><?= e($ing['quantite']) ?></small><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <div class="lt-cook-final">
        <?php if ($mealKcal > 0 || $mealProtein > 0): ?>
            <p class="lt-cook-macros">
                <?php if ($mealKcal > 0): ?><span class="is-kcal"><i class="icofont-fire-burn" aria-hidden="true"></i><bdi dir="ltr"><?= $mealKcal ?> kcal</bdi></span><?php endif; ?>
                <?php if ($mealProtein > 0): ?><span class="is-protein"><i class="icofont-muscle" aria-hidden="true"></i><?= sprintf($t['etsi_v_protein'], $mealProtein) ?></span><?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ($portions !== ''): ?><p class="mb-1"><?= e($portions) ?></p><?php endif; ?>
        <?php if ($alternative !== ''): ?><p class="mb-0 text-muted"><i class="icofont-exchange mr-1" aria-hidden="true"></i><?= e($alternative) ?></p><?php endif; ?>
    </div>
</details>
