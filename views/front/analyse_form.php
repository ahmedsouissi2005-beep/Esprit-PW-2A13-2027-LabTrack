<?php
/**
 * views/front/analyse_form.php
 * Vérification d'un bilan lu (ou saisie à la main, ou modification) avant enregistrement.
 * Variables : $bilan (BilanModel|null), $form, $rows, $errors, $parsed (résultat du lecteur ou null),
 *             $catalog, $owners, $ownerKey, $patientName
 */
$heading = $bilan ? $t['an_edit_title'] : $t['an_check_title'];
$rowErrors = $errors['row'] ?? [];
$catalogNames = [];
foreach ($catalog as $code => $a) {
    $catalogNames[$code] = $t['an_' . $code . '_name'] ?? $a['label'];
}
asort($catalogNames);
$fieldErr = function (string $name) use ($errors): string {
    return isset($errors[$name]) && is_string($errors[$name])
        ? '<div class="invalid-feedback d-block" id="err-' . e($name) . '">' . e($errors[$name]) . '</div>' : '';
};
$describedBy = fn(string $name): string => isset($errors[$name]) ? ' aria-describedby="err-' . e($name) . '" aria-invalid="true"' : '';
$catalogSelect = function (string $name, ?string $selected, string $id) use ($catalogNames, $catalog, $t): string {
    $html = '<select name="' . e($name) . '" id="' . e($id) . '" class="form-control form-control-sm" data-an-code>'
        . '<option value="">' . e($t['an_other_analysis']) . '</option>';
    foreach ($catalogNames as $code => $label) {
        $a = $catalog[$code];
        $html .= '<option value="' . e($code) . '" data-label="' . e($a['label']) . '" data-unit="' . e($a['unit']) . '" data-min="' . e(anInput($a['min'])) . '" data-max="' . e(anInput($a['max'])) . '"'
            . ($selected === $code ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
};
$rowHtml = function (string $i, array $r, ?string $err) use ($catalogSelect, $t): string {
    $raw = $r['raw'] ?? [];
    $val = fn(string $k) => array_key_exists($k, $raw) ? (string) $raw[$k] : anInput($r[$k] ?? null);
    $flags = '';
    if (!empty($r['ref_source']) && $r['ref_source'] === 'catalogue') {
        $flags .= '<span class="an-flag">' . e($t['an_flag_catalog_range']) . '</span>';
    }
    if (!empty($r['check'])) {
        $flags .= '<span class="an-flag an-flag-warn">' . e($t['an_flag_check_unit']) . '</span>';
    }
    return '<tr class="an-row' . ($err ? ' has-error' : '') . '" data-an-row>'
        . '<td data-label="' . e($t['an_col_analysis']) . '">' . $catalogSelect('r[' . $i . '][code]', $r['code'] ?? null, 'an-code-' . $i)
        . '<label class="sr-only" for="an-nom-' . $i . '">' . e($t['an_col_name']) . '</label>'
        . '<input type="text" name="r[' . $i . '][nom]" id="an-nom-' . $i . '" class="form-control form-control-sm mt-1" maxlength="120" value="' . e((string) ($r['nom'] ?? '')) . '" placeholder="' . e($t['an_col_name']) . '" data-an-nom>'
        . $flags . ($err ? '<div class="an-row-error" role="alert">' . e($err) . '</div>' : '') . '</td>'
        . '<td data-label="' . e($t['an_col_value']) . '"><input type="text" inputmode="decimal" name="r[' . $i . '][valeur]" aria-label="' . e($t['an_col_value']) . '" class="form-control form-control-sm" maxlength="14" value="' . e($val('valeur')) . '" data-an-num required></td>'
        . '<td data-label="' . e($t['an_col_unit']) . '"><input type="text" name="r[' . $i . '][unite]" aria-label="' . e($t['an_col_unit']) . '" class="form-control form-control-sm" maxlength="20" value="' . e((string) ($r['unite'] ?? '')) . '" data-an-unit required></td>'
        . '<td data-label="' . e($t['an_col_min']) . '"><input type="text" inputmode="decimal" name="r[' . $i . '][ref_min]" aria-label="' . e($t['an_col_min']) . '" class="form-control form-control-sm" maxlength="14" value="' . e($val('ref_min')) . '" data-an-num data-an-min></td>'
        . '<td data-label="' . e($t['an_col_max']) . '"><input type="text" inputmode="decimal" name="r[' . $i . '][ref_max]" aria-label="' . e($t['an_col_max']) . '" class="form-control form-control-sm" maxlength="14" value="' . e($val('ref_max')) . '" data-an-num data-an-max></td>'
        . '<td class="text-right"><button type="button" class="btn btn-sm btn-outline-danger" data-an-remove aria-label="' . e($t['an_remove_row']) . '">×</button></td>'
        . '</tr>';
};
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
                    <h1 class="text-capitalize mb-5 text-lg"><?= e($heading) ?></h1>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section an-page">
    <div class="container">
        <p><a class="lt-link" href="<?= $bilan ? 'index.php?page=analyse_bilan&amp;id=' . $bilan->getId() : 'index.php?page=analyses' ?>"><i class="icofont-long-arrow-left mr-1" aria-hidden="true"></i><?= e($t['btn_cancel']) ?></a></p>

        <?php if ($parsed): ?>
            <div class="alert alert-info" role="status">
                <?php if (!empty($parsed['ai'])): ?><span class="an-ai-badge"><?= e($t['an_ai_badge']) ?></span> <?php endif; ?>
                <strong><?= sprintf(e($t['an_read_ok']), count($parsed['results'])) ?></strong> <?= e(!empty($parsed['ai']) ? $t['an_ai_read_check'] : $t['an_read_check']) ?>
            </div>
            <?php if ($parsed['unread']): ?>
                <details class="lt-card an-unread mb-4">
                    <summary><?= sprintf(e($t['an_unread_title']), count($parsed['unread'])) ?></summary>
                    <p class="an-muted mt-2"><?= e($t['an_unread_help']) ?></p>
                    <ul><?php foreach ($parsed['unread'] as $line): ?><li><code><?= e($line) ?></code></li><?php endforeach; ?></ul>
                </details>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert"><?= e($t['an_err_fix_below']) ?><?= isset($errors['rows']) ? ' ' . e($errors['rows']) : '' ?></div>
        <?php endif; ?>

        <form method="POST" action="index.php?page=analyse_save" enctype="multipart/form-data" novalidate data-an-form
              data-msg-num="<?= e($t['an_js_num']) ?>" data-msg-required="<?= e($t['an_js_required']) ?>" data-msg-pair="<?= e($t['an_err_row_refpair']) ?>"
              data-msg-rows="<?= e($t['an_err_no_result']) ?>" data-msg-future="<?= e($t['an_err_date_future']) ?>" data-max-rows="<?= AnalyseController::MAX_RESULTS ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <?php if ($bilan): ?><input type="hidden" name="id" value="<?= $bilan->getId() ?>"><?php endif; ?>
            <input type="hidden" name="MAX_FILE_SIZE" value="<?= AnalyseController::FILE_MAX_BYTES ?>">

            <div class="lt-card mb-4">
                <h2 class="an-h2 mb-3"><?= e($t['an_section_info']) ?></h2>
                <div class="form-row">
                    <div class="form-group col-md-5">
                        <label for="an-titre"><?= e($t['an_f_titre']) ?> *</label>
                        <input type="text" id="an-titre" name="titre" class="form-control <?= isset($errors['titre']) ? 'is-invalid' : '' ?>" maxlength="150" required value="<?= e($form['titre']) ?>"<?= $describedBy('titre') ?>>
                        <?= $fieldErr('titre') ?>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="an-date"><?= e($t['an_f_date']) ?> *</label>
                        <input type="date" id="an-date" name="date_bilan" class="form-control <?= isset($errors['date_bilan']) ? 'is-invalid' : '' ?>" max="<?= date('Y-m-d') ?>" required value="<?= e($form['date_bilan']) ?>"<?= $describedBy('date_bilan') ?>>
                        <?= $fieldErr('date_bilan') ?>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="an-labo"><?= e($t['an_f_labo']) ?></label>
                        <input type="text" id="an-labo" name="laboratoire" class="form-control <?= isset($errors['laboratoire']) ? 'is-invalid' : '' ?>" maxlength="120" value="<?= e($form['laboratoire']) ?>"<?= $describedBy('laboratoire') ?>>
                        <?= $fieldErr('laboratoire') ?>
                    </div>
                </div>
            </div>

            <div class="lt-card mb-4">
                <h2 class="an-h2 mb-1"><?= e($t['an_section_results']) ?></h2>
                <p class="an-muted"><?= e($t['an_section_results_help']) ?></p>
                <div class="table-responsive">
                    <table class="table an-table an-edit-table">
                        <thead>
                        <tr>
                            <th scope="col"><?= e($t['an_col_analysis']) ?></th>
                            <th scope="col"><?= e($t['an_col_value']) ?></th>
                            <th scope="col"><?= e($t['an_col_unit']) ?></th>
                            <th scope="col"><?= e($t['an_col_min']) ?></th>
                            <th scope="col"><?= e($t['an_col_max']) ?></th>
                            <th scope="col"><span class="sr-only"><?= e($t['col_actions']) ?></span></th>
                        </tr>
                        </thead>
                        <tbody data-an-rows>
                        <?php foreach (array_values($rows) as $i => $r): ?>
                            <?= $rowHtml((string) $i, $r, $rowErrors[$i + 1] ?? null) ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-an-add><i class="icofont-plus mr-1" aria-hidden="true"></i><?= e($t['an_add_row']) ?></button>
                <template id="anRowTemplate"><?= $rowHtml('__i__', ['code' => null, 'nom' => '', 'unite' => ''], null) ?></template>
            </div>

            <div class="lt-card mb-4">
                <h2 class="an-h2 mb-3"><?= e($t['an_section_more']) ?></h2>
                <div class="form-group">
                    <label for="an-file"><?= e($t['an_f_file']) ?></label>
                    <input type="file" id="an-file" name="fichier" class="form-control-file <?= isset($errors['fichier']) ? 'is-invalid' : '' ?>" accept="application/pdf,image/jpeg,image/png,image/webp"<?= $describedBy('fichier') ?>>
                    <small class="form-text an-muted"><?= e($t['an_f_file_help']) ?></small>
                    <?php if (!empty($pendingFile)): ?>
                        <p class="mt-2 mb-0 an-pending"><i class="icofont-attachment mr-1" aria-hidden="true"></i><?= e($t['an_ai_pending_file']) ?></p>
                    <?php endif; ?>
                    <?= $fieldErr('fichier') ?>
                    <?php if ($bilan && $bilan->getFichier()): ?>
                        <p class="mt-2 mb-0"><a class="lt-link" href="index.php?page=analyse_file&amp;id=<?= $bilan->getId() ?>" target="_blank" rel="noopener"><?= e($t['an_see_file']) ?></a>
                            <label class="an-check ml-3"><input type="checkbox" name="remove_file" value="1"> <?= e($t['an_remove_file']) ?></label></p>
                    <?php endif; ?>
                </div>
                <div class="form-group mb-0">
                    <label for="an-notes"><?= e($t['an_f_notes']) ?></label>
                    <textarea id="an-notes" name="notes" rows="3" maxlength="1000" class="form-control <?= isset($errors['notes']) ? 'is-invalid' : '' ?>"<?= $describedBy('notes') ?>><?= e($form['notes']) ?></textarea>
                    <?= $fieldErr('notes') ?>
                </div>
            </div>

            <div class="an-form-actions">
                <button type="submit" class="btn btn-main btn-round-full"><i class="icofont-check mr-1" aria-hidden="true"></i><?= e($bilan ? $t['btn_save'] : $t['an_btn_save']) ?></button>
                <a class="btn btn-outline-secondary btn-round-full" href="index.php?page=analyses"><?= e($t['btn_cancel']) ?></a>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php require_once __DIR__ . '/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/js/analyses.js')) ?>"></script>
</body>
</html>
