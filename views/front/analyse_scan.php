<?php
/**
 * views/front/analyse_scan.php
 * "Lire un bilan" : le patient colle le texte du compte rendu du laboratoire.
 * Variables : $text, $errors, $owners, $ownerKey, $patientName, $flash
 */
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

<section class="page-title bg-1">
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <span class="text-white"><?= e($patientName) ?></span>
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($t['an_scan_title']) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section an-page">
    <div class="container">
        <p><a class="lt-link" href="index.php?page=analyses"><i class="icofont-long-arrow-left mr-1" aria-hidden="true"></i><?= e($t['an_back']) ?></a></p>
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= e($t[$flash['message']] ?? '') ?></div>
        <?php endif; ?>

        <?= anOwnerPicker($owners, $ownerKey, 'scan_bilan', $t) ?>

        <div class="row">
            <div class="col-lg-8 mb-4">
                <?php if (!empty($aiEnabled)): ?>
                    <!-- Lecture par l'IA d'une photo ou d'un PDF (accord du patient à chaque envoi) -->
                    <form method="POST" action="index.php?page=scan_bilan" enctype="multipart/form-data" class="lt-card an-ai-card mb-4" id="ai" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="mode" value="ai">
                        <input type="hidden" name="MAX_FILE_SIZE" value="<?= AnalyseController::FILE_MAX_BYTES ?>">
                        <h2 class="an-h2 mb-2"><span class="an-ai-badge"><?= e($t['an_ai_badge']) ?></span> <?= e($t['an_ai_read_title']) ?></h2>
                        <p class="an-muted"><?= e($t['an_ai_read_help']) ?></p>
                        <?php if (!empty($errors['ai'])): ?>
                            <div class="alert alert-danger" role="alert" id="an-ai-err"><?= e($errors['ai']) ?></div>
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="an-photo"><?= e($t['an_ai_file']) ?></label>
                            <input type="file" id="an-photo" name="photo" class="form-control-file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
                            <small class="form-text an-muted"><?= e($t['an_f_file_help']) ?></small>
                        </div>
                        <label class="an-consent"><input type="checkbox" name="ai_consent" value="1" required> <?= e($t['an_ai_consent_file']) ?></label>
                        <div class="an-form-actions">
                            <button type="submit" class="btn btn-main btn-round-full" data-an-busy="<?= e($t['an_ai_busy']) ?>"><i class="icofont-robot mr-1" aria-hidden="true"></i><?= e($t['an_ai_read_btn']) ?></button>
                        </div>
                    </form>
                <?php endif; ?>
                <form method="POST" action="index.php?page=scan_bilan" class="lt-card" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <h2 class="an-h2 mb-2"><label for="an-text"><?= e($t['an_scan_label']) ?></label></h2>
                    <p class="an-muted" id="an-text-help"><?= e($t['an_scan_help']) ?></p>
                    <textarea id="an-text" name="texte" rows="14" maxlength="20000" class="form-control an-textarea <?= isset($errors['texte']) ? 'is-invalid' : '' ?>"
                              aria-describedby="an-text-help<?= isset($errors['texte']) ? ' an-text-err' : '' ?>" placeholder="<?= e($t['an_scan_placeholder']) ?>" required><?= e($text) ?></textarea>
                    <?php if (isset($errors['texte'])): ?>
                        <div class="invalid-feedback d-block" id="an-text-err" role="alert"><?= e($errors['texte']) ?></div>
                    <?php endif; ?>
                    <div class="an-form-actions">
                        <button type="submit" class="btn btn-main btn-round-full"><i class="icofont-search-document mr-1" aria-hidden="true"></i><?= e($t['an_btn_read_now']) ?></button>
                        <button type="button" class="btn btn-outline-secondary btn-round-full" data-an-example><?= e($t['an_btn_example']) ?></button>
                        <a class="btn btn-link" href="index.php?page=scan_bilan&amp;manual=1"><?= e($t['an_btn_manual']) ?></a>
                    </div>
                </form>
            </div>
            <div class="col-lg-4 mb-4">
                <div class="lt-card an-howto">
                    <h2 class="an-h2 mb-3"><?= e($t['an_howto_title']) ?></h2>
                    <ol class="an-steps">
                        <li><?= e($t['an_howto_1']) ?></li>
                        <li><?= e($t['an_howto_2']) ?></li>
                        <li><?= e($t['an_howto_3']) ?></li>
                    </ol>
                    <p class="an-muted mb-0"><i class="icofont-lock mr-1" aria-hidden="true"></i><?= e($t['an_howto_private']) ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Exemple de compte rendu (bouton "Essayer avec un exemple") : lu par assets/js/analyses.js -->
<script type="application/json" id="anExample"><?= json_encode($t['an_example_text'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/analyses.js')) ?>"></script>
</body>
</html>
