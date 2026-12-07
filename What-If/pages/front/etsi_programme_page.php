<?php
/**
 * What-If/pages/front/etsi_programme_page.php
 * Page « Mon programme » du module What-If, en 2 parties affichées une à la fois :
 *  1. Mon programme : etsi_programme.php (même dossier) ;
 *  2. Mon suivi : etsi_suivi.php (même dossier).
 * Les 2 liens en haut (#partie-programme, #partie-suivi) changent la partie visible sans recharger la page
 * (What-If/assets/js/etsi-parties.js) ; sans JavaScript, les 2 parties restent l'une sous l'autre.
 * Sans programme : invitation à remplir le formulaire (index.php?page=etsi_programme_form).
 * Variables : $part (partie affichée en premier), $programme (ProgrammeModel|null), $programmes, $suivis,
 *             $period, $editing, $old, $errors, $flash
 */
$parts = ['programme' => 'icofont-dashboard-web', 'suivi' => 'icofont-chart-line'];

// Outils d'affichage communs aux 2 parties : décimal (1,5), entier avec séparateur de milliers (2 070)
$num = fn($v, int $dec = 1): string => rtrim(rtrim(number_format((float) $v, $dec, $lang === 'fr' ? ',' : '.', ' '), '0'), ',.');
$int = fn($v): string => number_format((int) round((float) $v), 0, '', $lang === 'fr' ? "\u{202F}" : ',');   // espace insécable en français
$list = fn($items): array => array_values(array_filter((array) $items, fn($x) => is_string($x) && trim($x) !== ''));
$opt = fn(string $key, $value): string => $t['etsi_o_' . $key . '_' . $value] ?? (string) $value;
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once LABTRACK_PATH . '/views/front/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('What-If/assets/css/what-if.css')) ?>">
</head>
<body id="top">
<?php require_once LABTRACK_PATH . '/views/front/includes/spinner.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/navbar.php'; ?>

<section class="page-title bg-1 lt-wi-hero">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= $t['mod_etsi'] ?></span>
                    <h1 class="mb-2 text-lg"><?= $t['etsi_p_title'] ?></h1>
                    <p class="lt-hero-intro mb-0"><?= $t['etsi_v_intro'] ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section lt-wi-section">
    <div class="container"<?= $programme ? ' data-parts data-part-default="' . e($part) . '"' : '' ?>>
        <?php require WHATIF_PATH . '/components/module_nav.php'; ?>

        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?php if (!$programme): ?>
            <div class="lt-part-empty">
                <i class="icofont-heart-beat-alt" aria-hidden="true"></i>
                <h2><?= $t['etsi_part_empty_title'] ?></h2>
                <p><?= $t['etsi_part_empty'] ?></p>
                <a class="btn btn-main btn-round-full" href="index.php?page=etsi_programme_form"><i class="icofont-plus mr-1" aria-hidden="true"></i><?= $t['etsi_f_title'] ?></a>
            </div>
        <?php else: ?>
            <!-- Les 2 parties de la page : un lien par partie -->
            <nav class="lt-parts mb-4" aria-label="<?= e($t['etsi_part_nav']) ?>">
                <?php foreach ($parts as $key => $icon): ?>
                    <a href="#partie-<?= $key ?>" class="lt-part-link<?= $key === $part ? ' active' : '' ?>" data-part-link="<?= $key ?>"<?= $key === $part ? ' aria-current="true"' : '' ?>>
                        <span class="lt-part-icon" aria-hidden="true"><i class="<?= $icon ?>"></i></span>
                        <span class="lt-part-text">
                            <strong><?= $t['etsi_part_' . $key] ?></strong>
                            <small><?= $t['etsi_part_' . $key . '_sub'] ?></small>
                        </span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Partie 1 : mon programme -->
            <section class="lt-part" id="partie-programme" data-part="programme" tabindex="-1" aria-labelledby="partTitle-programme">
                <h2 class="sr-only" id="partTitle-programme"><?= $t['etsi_part_programme'] ?></h2>
                <?php require __DIR__ . '/etsi_programme.php'; ?>
            </section>

            <!-- Partie 2 : mon suivi -->
            <section class="lt-part" id="partie-suivi" data-part="suivi" tabindex="-1" aria-labelledby="partTitle-suivi">
                <h2 class="sr-only" id="partTitle-suivi"><?= $t['etsi_part_suivi'] ?></h2>
                <?php require __DIR__ . '/etsi_suivi.php'; ?>
            </section>
        <?php endif; ?>
    </div>
</section>

<?php require_once LABTRACK_PATH . '/views/front/includes/footer.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/scripts.php'; ?>
<?php if ($programme): ?>
    <script src="<?= e(asset('What-If/assets/js/etsi-parties.js')) ?>"></script>
    <script src="<?= e(asset('What-If/assets/js/etsi-programme.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
