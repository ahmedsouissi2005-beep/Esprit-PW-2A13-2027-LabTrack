<?php
/**
 * views/front/analyse_bilan.php
 * Un bilan expliqué : résumé, chaque résultat avec sa jauge et un texte simple,
 * questions à poser au médecin, impression.
 * Variables : $bilan (BilanModel), $results (ResultatModel[]), $person, $previous (BilanModel|null), $inDossier, $flash
 */
$abnormal = array_values(array_filter($results, fn(ResultatModel $r) => in_array($r->getStatut(), ['bas', 'eleve'], true)));
$normal = count(array_filter($results, fn(ResultatModel $r) => $r->getStatut() === 'normal'));
// Les anormaux en premier, puis l'ordre du bilan
$sorted = $results;
usort($sorted, fn($a, $b) => (in_array($a->getStatut(), ['bas', 'eleve'], true) ? 0 : 1) <=> (in_array($b->getStatut(), ['bas', 'eleve'], true) ? 0 : 1));
$questions = [];
foreach ($abnormal as $r) {
    $q = AnalyseController::explanation($r, $t)['question'];
    if ($q !== '') {
        $questions[] = $q;
    }
}
if (count($abnormal) > 0) {
    $questions[] = $t['an_q_general'];
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once __DIR__ . '/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/analyses.css')) ?>">
</head>
<body id="top">
<?php require_once __DIR__ . '/includes/spinner.php'; ?>
<?php require_once __DIR__ . '/includes/navbar.php'; ?>

<section class="page-title bg-1 an-no-print">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= e($person) ?> · <?= e(anDate($bilan->getDateBilan())) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($bilan->getTitre()) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section an-page">
    <div class="container">
        <p class="an-no-print"><a class="lt-link" href="index.php?page=analyses"><i class="icofont-long-arrow-left mr-1" aria-hidden="true"></i><?= e($t['an_back']) ?></a></p>
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> an-no-print" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <!-- En-tête imprimé -->
        <div class="an-print-head">
            <strong>LabTrack</strong> · <?= e($t['mod_analyses']) ?><br>
            <?= e($person) ?> · <?= e($bilan->getTitre()) ?> · <?= e(anDate($bilan->getDateBilan())) ?><?= $bilan->getLaboratoire() !== '' ? ' · ' . e($bilan->getLaboratoire()) : '' ?>
        </div>

        <div class="row">
            <div class="col-lg-8 mb-4">
                <div class="lt-card an-summary <?= $abnormal ? 'is-abnormal' : 'is-normal' ?>">
                    <p class="an-summary-big">
                        <?php if ($abnormal): ?>
                            <span aria-hidden="true">!</span> <?= sprintf(e($t['an_summary_abnormal']), count($abnormal), count($results)) ?>
                        <?php else: ?>
                            <span aria-hidden="true">✓</span> <?= sprintf(e($t['an_summary_normal']), $normal) ?>
                        <?php endif; ?>
                    </p>
                    <p class="mb-0 an-muted">
                        <?= e(anDate($bilan->getDateBilan())) ?><?= $bilan->getLaboratoire() !== '' ? ' · ' . e($bilan->getLaboratoire()) : '' ?>
                        <?php if ($inDossier): ?> · <i class="icofont-file-document" aria-hidden="true"></i> <?= e($t['an_in_dossier']) ?><?php endif; ?>
                    </p>
                    <?php if ($bilan->getNotes() !== ''): ?>
                        <p class="mt-2 mb-0"><strong><?= e($t['an_f_notes']) ?> :</strong> <?= nl2br(e($bilan->getNotes())) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-4 mb-4 an-no-print">
                <div class="lt-card an-side-actions">
                    <button type="button" class="btn btn-main btn-block" data-print><i class="icofont-print mr-1" aria-hidden="true"></i><?= e($t['an_btn_print']) ?></button>
                    <?php if ($previous): ?>
                        <a class="btn btn-outline-primary btn-block" href="index.php?page=analyse_compare&amp;a=<?= $previous->getId() ?>&amp;b=<?= $bilan->getId() ?>"><i class="icofont-chart-line mr-1" aria-hidden="true"></i><?= sprintf(e($t['an_btn_compare_prev']), e(anDate($previous->getDateBilan()))) ?></a>
                    <?php endif; ?>
                    <?php if ($bilan->getFichier()): ?>
                        <a class="btn btn-outline-secondary btn-block" href="index.php?page=analyse_file&amp;id=<?= $bilan->getId() ?>" target="_blank" rel="noopener"><i class="icofont-attachment mr-1" aria-hidden="true"></i><?= e($t['an_see_file']) ?></a>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary btn-block" href="index.php?page=analyse_edit&amp;id=<?= $bilan->getId() ?>"><?= e($t['btn_edit']) ?></a>
                    <form method="POST" action="index.php?page=analyse_delete" data-confirm="<?= e($t['an_confirm_delete']) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $bilan->getId() ?>">
                        <button type="submit" class="btn btn-outline-danger btn-block"><?= e($t['btn_delete']) ?></button>
                    </form>
                </div>
            </div>
        </div>

        <?php if ($questions): ?>
            <div class="lt-card mb-4 an-questions">
                <h2 class="an-h2 mb-2"><i class="icofont-doctor mr-1" aria-hidden="true"></i><?= e($t['an_questions_title']) ?></h2>
                <p class="an-muted"><?= e($t['an_questions_sub']) ?></p>
                <ul class="an-qlist"><?php foreach ($questions as $q): ?><li><?= e($q) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <?php if ($aiEnabled || $aiNotes): $hasSummary = (bool) array_filter($aiNotes, fn($n) => $n['question'] === null && $n['langue'] === $lang); ?>
            <!-- Assistant IA : explication simple et questions sur CE bilan (réponses gardées avec le bilan) -->
            <div class="lt-card mb-4 an-ai-card" id="ai">
                <h2 class="an-h2 mb-1"><span class="an-ai-badge"><?= e($t['an_ai_badge']) ?></span> <?= e($t['an_ai_title']) ?></h2>
                <p class="an-muted"><?= e($t['an_ai_sub']) ?></p>

                <?php foreach ($aiNotes as $n): ?>
                    <div class="an-ai-note" <?= $n['langue'] === 'ar' ? 'dir="rtl" lang="ar"' : 'lang="' . e($n['langue']) . '"' ?>>
                        <?php if ($n['question'] !== null): ?>
                            <p class="an-ai-q"><strong><?= e($t['an_ai_you']) ?> :</strong> <?= e($n['question']) ?></p>
                        <?php else: ?>
                            <p class="an-ai-q"><strong><?= e($t['an_ai_summary']) ?></strong></p>
                        <?php endif; ?>
                        <p class="an-ai-a mb-1"><?= nl2br(e($n['reponse'])) ?></p>
                        <p class="an-muted mb-0"><small><?= e($t['an_ai_generated']) ?> · <?= e(anDate($n['created_at'])) ?> <?= e(substr($n['created_at'], 11, 5)) ?></small></p>
                    </div>
                <?php endforeach; ?>

                <?php if ($aiEnabled): ?>
                    <div class="an-no-print">
                        <?php if (!$hasSummary): ?>
                            <form method="POST" action="index.php?page=analyse_ai" class="an-ai-form">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $bilan->getId() ?>">
                                <input type="hidden" name="action" value="summary">
                                <label class="an-consent"><input type="checkbox" name="ai_consent" value="1" required> <?= e($t['an_ai_consent_results']) ?></label>
                                <button type="submit" class="btn btn-main btn-round-full" data-an-busy="<?= e($t['an_ai_busy']) ?>"><i class="icofont-robot mr-1" aria-hidden="true"></i><?= e($t['an_ai_explain_btn']) ?></button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="index.php?page=analyse_ai" class="an-ai-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $bilan->getId() ?>">
                            <input type="hidden" name="action" value="question">
                            <label for="an-question"><?= e($t['an_ai_ask_label']) ?></label>
                            <textarea id="an-question" name="question" rows="2" minlength="3" maxlength="300" class="form-control" placeholder="<?= e($t['an_ai_ask_placeholder']) ?>" required></textarea>
                            <label class="an-consent"><input type="checkbox" name="ai_consent" value="1" required> <?= e($t['an_ai_consent_results']) ?></label>
                            <button type="submit" class="btn btn-outline-primary btn-round-full" data-an-busy="<?= e($t['an_ai_busy']) ?>"><?= e($t['an_ai_ask_btn']) ?></button>
                            <p class="an-muted mt-2 mb-0"><small><?= sprintf(e($t['an_ai_left']), (int) $aiLeft) ?></small></p>
                        </form>
                    </div>
                <?php endif; ?>
                <p class="an-disclaimer mb-0"><?= e($t['an_ai_disclaimer']) ?></p>
            </div>
        <?php endif; ?>

        <h2 class="an-h2 mb-3"><?= e($t['an_results_title']) ?></h2>
        <div class="row">
            <?php foreach ($sorted as $r): $ex = AnalyseController::explanation($r, $t); $st = $r->getStatut(); ?>
                <div class="col-md-6 mb-4">
                    <article class="lt-card an-result an-result-<?= e($st) ?> h-100">
                        <header class="an-result-head">
                            <h3 class="an-result-name"><?= e(AnalyseController::displayName($r, $t)) ?></h3>
                            <?= anChip($st, $t) ?>
                        </header>
                        <p class="an-result-value"><?= e(anNum($r->getValeur())) ?> <small><?= e($r->getUnite()) ?></small></p>
                        <?php if (anRange($r->getRefMin(), $r->getRefMax()) !== ''): ?>
                            <p class="an-muted mb-2"><?= e($t['an_normal_range']) ?> : <?= e(anRange($r->getRefMin(), $r->getRefMax())) ?> <?= e($r->getUnite()) ?></p>
                        <?php endif; ?>
                        <?= anGauge($r, $t) ?>
                        <?php if ($ex['what'] !== ''): ?><p class="an-what mt-3 mb-1"><?= e($ex['what']) ?></p><?php endif; ?>
                        <?php if ($ex['meaning'] !== ''): ?><p class="an-meaning mb-0"><?= e($ex['meaning']) ?></p><?php endif; ?>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="an-disclaimer"><?= e($t['an_disclaimer']) ?></p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/analyses.js')) ?>"></script>
</body>
</html>
