<?php
/**
 * What-If/pages/back/etsi_admin.php
 * Backoffice du module "Et si…" :
 *  1. assistant What-If : état de Gemini et chiffres globaux (jamais le contenu des conversations) ;
 *  2. programmes bien-être : chiffres globaux (jamais les réponses, les programmes ni le suivi des patients) ;
 *  3. catalogue d'aliments : catégories (CRUD) et aliments (CRUD, recherche, filtre, tri,
 *     activer / désactiver). Les aliments actifs servent à composer les repas des programmes.
 * Variables : $gemini (configured, model), $assistant (ConversationService::stats), $coach (ProgrammeController::adminStats),
 *             $categories (CategorieModel[]), $aliments (AlimentModel[]), $query, $catFilter, $sort, $flash
 */
$svg = fn(string $d): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$goalMax = max(1, max($coach['goals']));
$errorMax = max(1, ...array_values($assistant['errors_24h'] ?: [0]));
$num = fn(float $v): string => rtrim(rtrim(number_format($v, 1, $lang === 'fr' ? ',' : '.', ''), '0'), ',.');
?>
<link rel="stylesheet" href="<?= e(asset('What-If/assets/css/what-if-admin.css')) ?>">
<?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>"><?= e($t[$flash['message']] ?? '') ?></div>
<?php endif; ?>

<div class="page-head">
    <div>
        <nav aria-label="Breadcrumb"><ol class="crumbs"><li><a href="index.php?page=admin"><?= $t['admin_dashboard'] ?></a></li><li aria-current="page"><?= $t['mod_etsi'] ?></li></ol></nav>
        <h1 class="page-title"><?= $t['etsi_admin_title'] ?></h1>
        <p class="page-sub"><?= $t['etsi_admin_sub'] ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline-primary" href="index.php?page=admin_etsi_categorie">+ <?= $t['etsi_a_cat_add'] ?></a>
        <a class="btn btn-primary" href="index.php?page=admin_etsi_aliment">+ <?= $t['etsi_a_food_add'] ?></a>
    </div>
</div>

<?php if ($gemini['configured']): ?>
    <div class="alert alert-success"><?= sprintf($t['etsi_admin_ai_on'], e($gemini['model'])) ?></div>
<?php else: ?>
    <div class="alert alert-warning"><?= $t['etsi_admin_ai_off'] ?></div>
<?php endif; ?>
<div class="alert alert-info"><?= $t['etsi_admin_privacy'] ?></div>

<!-- 1. Assistant What-If -->
<h2 class="lt-admin-title" id="aiTitle"><?= $t['etsi_admin_ai_title'] ?></h2>
<p class="lt-admin-sub"><?= $t['etsi_admin_ai_sub'] ?></p>
<section class="kpi-grid" aria-labelledby="aiTitle">
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-teal"><?= $svg('<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_ai_conversations'] ?></span></div>
        <p class="kpi-value"><?= (int) $assistant['conversations'] ?></p>
        <p class="kpi-note"><?= sprintf($t['etsi_admin_ai_users'], (int) $assistant['users']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-amber"><?= $svg('<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_ai_questions'] ?></span></div>
        <p class="kpi-value"><?= (int) $assistant['questions'] ?></p>
        <p class="kpi-note"><?= sprintf($t['etsi_admin_ai_urgences'], (int) $assistant['urgences']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-info"><?= $svg('<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_ai_calls'] ?></span></div>
        <p class="kpi-value"><?= (int) $assistant['calls_24h'] ?></p>
        <p class="kpi-note"><?= sprintf($t['etsi_admin_ai_calls_note'], (int) $assistant['ok_24h']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-green"><?= $svg('<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_ai_time'] ?></span></div>
        <p class="kpi-value"><?= $assistant['avg_ms'] > 0 ? $num($assistant['avg_ms'] / 1000) : '—' ?></p>
        <p class="kpi-note"><?= $t['etsi_admin_ai_time_note'] ?></p>
    </div>
</section>

<!-- 2. Programmes bien-être -->
<h2 class="lt-admin-title" id="progTitle"><?= $t['etsi_admin_coach'] ?></h2>
<p class="lt-admin-sub"><?= $t['etsi_admin_coach_sub'] ?></p>
<section class="kpi-grid" aria-labelledby="progTitle">
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-teal"><?= $svg('<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_coach_programmes'] ?></span></div>
        <p class="kpi-value"><?= (int) $coach['programmes'] ?></p>
        <p class="kpi-note"><?= sprintf($t['etsi_admin_coach_users'], (int) $coach['users']) ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-info"><?= $svg('<path d="m12 3 1.9 5.8L20 10l-6.1 1.2L12 17l-1.9-5.8L4 10l6.1-1.2z"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_coach_ai_made'] ?></span></div>
        <p class="kpi-value"><?= (int) $coach['programmes_ai'] ?></p>
        <p class="kpi-note"><?= $t['etsi_admin_coach_ai_made_note'] ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-amber"><?= $svg('<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_coach_length'] ?></span></div>
        <p class="kpi-value"><?= (int) $coach['avg_weeks'] ?></p>
        <p class="kpi-note"><?= $t['etsi_admin_coach_length_note'] ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-green"><?= $svg('<path d="M20 6 9 17l-5-5"/>') ?></span><span class="kpi-label"><?= $t['etsi_admin_coach_suivis'] ?></span></div>
        <p class="kpi-value"><?= (int) $coach['suivis'] ?></p>
        <p class="kpi-note"><?= $t['etsi_admin_coach_suivis_note'] ?></p>
    </div>
    <div class="kpi">
        <div class="kpi-top"><span class="kpi-icon tone-info"><?= $svg('<path d="M3 11h18"/><path d="M5 11a7 7 0 0 0 14 0"/><path d="M12 3v4"/>') ?></span><span class="kpi-label"><?= $t['etsi_a_catalogue'] ?></span></div>
        <p class="kpi-value"><?= (int) $coach['aliments_on'] ?></p>
        <p class="kpi-note"><?= sprintf($t['etsi_a_catalogue_note'], (int) $coach['aliments'], (int) $coach['categories']) ?></p>
    </div>
</section>

<div class="row g-3 mt-0 mb-3">
    <div class="col-xl-6">
        <section class="panel h-100" aria-labelledby="goalsTitle">
            <div class="panel-head"><div>
                <h2 class="panel-title" id="goalsTitle"><?= $t['etsi_admin_coach_goals'] ?></h2>
                <p class="panel-sub"><?= $t['etsi_admin_coach_goals_sub'] ?></p>
            </div></div>
            <div class="panel-body">
                <ul class="bar-list">
                    <?php foreach ($coach['goals'] as $goal => $n): ?>
                        <li>
                            <span class="bar-label"><?= $t['etsi_o_objectif_' . $goal] ?></span>
                            <span class="meter meter-good" aria-hidden="true"><span style="width:<?= (int) round($n * 100 / $goalMax) ?>%"></span></span>
                            <span class="bar-value"><?= (int) $n ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
    </div>
    <div class="col-xl-6">
        <!-- Erreurs des appels à Gemini (assistant et programmes) : codes techniques, utiles pour le diagnostic -->
        <section class="panel h-100" aria-labelledby="errorsTitle">
            <div class="panel-head"><div>
                <h2 class="panel-title" id="errorsTitle"><?= $t['etsi_admin_ai_errors'] ?></h2>
            </div></div>
            <div class="panel-body">
                <?php if (!$assistant['errors_24h']): ?>
                    <p class="mb-0 text-muted"><?= $t['etsi_admin_ai_no_errors'] ?></p>
                <?php else: ?>
                    <ul class="bar-list">
                        <?php foreach ($assistant['errors_24h'] as $code => $n): ?>
                            <li>
                                <span class="bar-label"><code><?= e((string) $code) ?></code></span>
                                <span class="meter meter-low" aria-hidden="true"><span style="width:<?= (int) round($n * 100 / $errorMax) ?>%"></span></span>
                                <span class="bar-value"><?= (int) $n ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<!-- 2. Catégories d'aliments (CRUD) -->
<section class="panel mb-3" id="catalogue" aria-labelledby="catTitle">
    <div class="panel-head">
        <div>
            <h2 class="panel-title" id="catTitle"><?= $t['etsi_a_categories'] ?></h2>
            <p class="panel-sub"><?= $t['etsi_a_categories_sub'] ?></p>
        </div>
        <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_etsi_categorie">+ <?= $t['etsi_a_cat_add'] ?></a>
    </div>
    <div class="table-wrap">
        <table class="table-data table-stack lt-etsi-table">
            <caption class="visually-hidden"><?= $t['etsi_a_categories'] ?></caption>
            <thead><tr>
                <th scope="col"><?= $t['etsi_a_f_nom'] ?></th>
                <th scope="col"><?= $t['etsi_a_f_role'] ?></th>
                <th scope="col"><?= $t['etsi_a_translations'] ?></th>
                <th scope="col"><?= $t['etsi_a_nb_foods'] ?></th>
                <th scope="col"><?= $t['col_actions'] ?></th>
            </tr></thead>
            <tbody>
            <?php if (!$categories): ?><tr><td colspan="5" class="text-center py-4"><?= $t['etsi_a_empty'] ?></td></tr><?php endif; ?>
            <?php foreach ($categories as $c): /** @var CategorieModel $c */ ?>
                <tr>
                    <td class="cell-main" data-label="<?= $t['etsi_a_f_nom'] ?>"><span class="person-name"><?= e($c->getNom($lang)) ?></span></td>
                    <td data-label="<?= $t['etsi_a_f_role'] ?>"><span class="status status-info"><?= $t['etsi_a_role_' . $c->getRole()] ?></span></td>
                    <td data-label="<?= $t['etsi_a_translations'] ?>"><small><?= e($c->getNomBrut('fr')) ?> · <span dir="rtl"><?= $c->getNomBrut('ar') !== '' ? e($c->getNomBrut('ar')) : '—' ?></span> · <?= $c->getNomBrut('en') !== '' ? e($c->getNomBrut('en')) : '—' ?></small></td>
                    <td data-label="<?= $t['etsi_a_nb_foods'] ?>"><a href="index.php?page=admin_etsi&amp;categorie=<?= $c->getId() ?>#aliments"><?= $c->getNbAliments() ?></a></td>
                    <td class="cell-actions">
                        <div class="lt-actions lt-actions-row">
                            <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_etsi_categorie&amp;id=<?= $c->getId() ?>"><?= $t['btn_edit'] ?></a>
                            <a class="btn btn-sm btn-outline-secondary" href="index.php?page=admin_etsi_aliment&amp;categorie=<?= $c->getId() ?>">+ <?= $t['etsi_a_food_short'] ?></a>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_etsi_categorie_delete"
                                  data-confirm="<?= e(sprintf($t['etsi_a_confirm_cat_delete'], $c->getNom($lang))) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $c->getId() ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" <?= $c->getNbAliments() > 0 ? 'disabled title="' . e($t['etsi_a_err_cat_not_empty']) . '"' : '' ?>><?= $t['btn_delete'] ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- 3. Aliments (CRUD avec jointure sur la catégorie) -->
<section class="panel" id="aliments" aria-labelledby="foodTitle">
    <div class="panel-head panel-head-flush">
        <h2 class="panel-title visually-hidden" id="foodTitle"><?= $t['etsi_a_foods'] ?></h2>
        <form class="filter-bar" role="search" method="get" action="index.php">
            <input type="hidden" name="page" value="admin_etsi">
            <div class="filter-search">
                <label for="fSearch" class="visually-hidden"><?= $t['etsi_a_search'] ?></label>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input id="fSearch" type="search" name="q" class="form-control" value="<?= e($query) ?>" placeholder="<?= e($t['etsi_a_search']) ?>" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="fCat"><?= $t['etsi_a_f_categorie_id'] ?></label>
                <select id="fCat" name="categorie" class="form-select">
                    <option value="0"><?= $t['etsi_a_all_categories'] ?></option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= $c->getId() ?>" <?= $catFilter === $c->getId() ? 'selected' : '' ?>><?= e($c->getNom($lang)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="fSort"><?= $t['etsi_a_sort'] ?></label>
                <select id="fSort" name="sort" class="form-select">
                    <?php foreach (['categorie', 'nom', 'kcal', 'proteines'] as $s): ?>
                        <option value="<?= $s ?>" <?= $sort === $s ? 'selected' : '' ?>><?= $t['etsi_a_sort_' . $s] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><?= $t['btn_search'] ?></button>
            <a class="btn btn-link btn-clear" href="index.php?page=admin_etsi#aliments"><?= $t['btn_reset'] ?></a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table-data table-stack lt-etsi-table">
            <caption class="visually-hidden"><?= $t['etsi_a_foods'] ?></caption>
            <thead><tr>
                <th scope="col"><?= $t['etsi_a_food_short'] ?></th>
                <th scope="col"><?= $t['etsi_a_f_categorie_id'] ?></th>
                <th scope="col"><?= $t['etsi_a_per100'] ?></th>
                <th scope="col"><?= $t['etsi_a_f_allergenes'] ?></th>
                <th scope="col"><?= $t['etsi_a_status'] ?></th>
                <th scope="col"><?= $t['col_actions'] ?></th>
            </tr></thead>
            <tbody>
            <?php if (!$aliments): ?><tr><td colspan="6" class="text-center py-4"><?= $t['etsi_a_empty'] ?></td></tr><?php endif; ?>
            <?php foreach ($aliments as $a): /** @var AlimentModel $a */ ?>
                <tr>
                    <td class="cell-main" data-label="<?= $t['etsi_a_food_short'] ?>">
                        <span class="person-name"><?= e($a->getNom($lang)) ?></span>
                        <span class="person-meta"><?= $a->getPortion() !== '' ? e($a->getPortion()) : '&nbsp;' ?><?= $a->isLocal() ? ' · ' . $t['etsi_a_local'] : '' ?></span>
                    </td>
                    <td data-label="<?= $t['etsi_a_f_categorie_id'] ?>"><?= e($a->getCategorieNom()) ?></td>
                    <td data-label="<?= $t['etsi_a_per100'] ?>"><strong><?= $a->getKcal() ?> kcal</strong><br><small>P <?= $num($a->getProteines()) ?> · G <?= $num($a->getGlucides()) ?> · L <?= $num($a->getLipides()) ?> g</small></td>
                    <td data-label="<?= $t['etsi_a_f_allergenes'] ?>"><?php foreach ($a->getAllergenesListe() as $al): ?><span class="status status-warning me-1"><?= e($al) ?></span><?php endforeach; ?><?= $a->getAllergenesListe() ? '' : '—' ?></td>
                    <td data-label="<?= $t['etsi_a_status'] ?>"><span class="status <?= $a->isActif() ? 'status-success' : 'status-neutral' ?>"><?= $a->isActif() ? $t['etsi_a_active'] : $t['etsi_a_inactive'] ?></span></td>
                    <td class="cell-actions">
                        <div class="lt-actions lt-actions-row">
                            <a class="btn btn-sm btn-outline-primary" href="index.php?page=admin_etsi_aliment&amp;id=<?= $a->getId() ?>"><?= $t['btn_edit'] ?></a>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_etsi_aliment_toggle">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $a->getId() ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $a->isActif() ? $t['etsi_a_deactivate'] : $t['etsi_a_activate'] ?></button>
                            </form>
                            <form class="lt-inline-form" method="POST" action="index.php?page=admin_etsi_aliment_delete"
                                  data-confirm="<?= e(sprintf($t['etsi_a_confirm_food_delete'], $a->getNom($lang))) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $a->getId() ?>">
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
