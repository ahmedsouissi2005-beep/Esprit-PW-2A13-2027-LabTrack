<?php
/**
 * views/front/etsi/etsi_programme_form.php
 * Formulaire « Préparer mon programme » : les questions de config/coach_questions.php, regroupées par
 * rubrique et pré-remplies avec le dossier médical du compte (badge « Dossier »). Le serveur revérifie chaque
 * réponse (ProgrammeController::readForm) ; assets/front/js/etsi-programme-form.js affiche les questions
 * conditionnelles, gère la case « Aucun » des listes et l'écran d'attente pendant la préparation.
 * Variables : $questions, $values, $errors (par champ ; '_form' : erreur générale), $prefilled, $medical, $from
 *             (programme précédent repris avec ?from=, ou null), $aiReady
 */
$groups = [];
foreach ($questions as $key => $def) {
    $groups[$def['group']][] = $key;
}
$groupIcons = ['profil' => 'icofont-user-alt-3', 'objectif' => 'icofont-flag', 'sommeil' => 'icofont-moon', 'habitudes' => 'icofont-coffee-cup',
               'sport' => 'icofont-gym-alt-3', 'alimentation' => 'icofont-food-basket', 'sante' => 'icofont-heart-beat-alt'];
$value = fn(string $key): string => is_string($values[$key] ?? null) ? $values[$key] : '';
$checked = fn(string $key): array => is_array($values[$key] ?? null) ? $values[$key] : [];
$badge = fn(string $key): string => in_array($key, $prefilled, true)
    ? ' <span class="lt-wi-badge" title="' . e($t['etsi_med_badge_help']) . '">' . $t['etsi_med_badge'] . '</span>' : '';
$help = fn(string $key): string => $t['etsi_f_help_' . $key] ?? '';
$invalid = fn(string $key): string => isset($errors[$key]) ? ' is-invalid' : '';
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" dir="<?= $dir ?>">
<head>
    <?php require_once LABTRACK_PATH . '/views/front/includes/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/front/css/what-if.css')) ?>">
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
                    <h1 class="mb-2 text-lg"><?= $t['etsi_f_title'] ?></h1>
                    <p class="lt-hero-intro mb-0"><?= $t['etsi_f_intro'] ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section lt-wi-section">
    <div class="container">
        <?php require LABTRACK_PATH . '/views/front/etsi/module_nav.php'; ?>

        <div class="lt-pf-top">
            <a class="lt-link" href="index.php?page=etsi_programme"><i class="icofont-simple-left mr-1" aria-hidden="true"></i><?= $t['etsi_f_back'] ?></a>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert"><?= isset($errors['_form']) ? e($errors['_form']) : $t['etsi_f_errors'] ?></div>
        <?php endif; ?>

        <!-- Dossier médical (lecture seule) : valeurs proposées, prudence si traitement ou maladie chronique -->
        <?php if (!$medical['has_dossier']): ?>
            <div class="lt-pf-notice">
                <i class="icofont-stethoscope-alt" aria-hidden="true"></i>
                <p><?= $t['etsi_med_none'] ?> <a class="lt-link" href="index.php?page=dossier"><?= $t['etsi_med_create'] ?></a></p>
            </div>
        <?php elseif ($prefilled): ?>
            <div class="lt-pf-notice">
                <i class="icofont-stethoscope-alt" aria-hidden="true"></i>
                <p><?= $t['etsi_med_prefilled'] ?></p>
            </div>
        <?php endif; ?>
        <?php if (!empty($from)): ?>
            <!-- Nouveau programme à partir d'un précédent (?from=) : réponses reprises, dernier poids du suivi -->
            <div class="lt-pf-notice">
                <i class="icofont-refresh" aria-hidden="true"></i>
                <p><?= sprintf($t['etsi_f_from'], e(date('d/m/Y', strtotime($from['date'])))) ?>
                    <?php if ($from['poids'] !== null): ?><?= sprintf($t['etsi_f_from_weight'], e(rtrim(rtrim(number_format($from['poids'], 1, $lang === 'fr' ? ',' : '.', ''), '0'), ',.'))) ?><?php endif; ?></p>
            </div>
        <?php endif; ?>
        <?php if (MedicalContext::needsCaution($medical)): ?>
            <p class="lt-wi-caution"><i class="icofont-warning-alt" aria-hidden="true"></i><span><?= $t['etsi_med_caution'] ?></span></p>
        <?php endif; ?>

        <form method="POST" action="index.php?page=etsi_programme_form" class="lt-pf" data-pf <?= validationAttrs($t) ?>>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <?php foreach ($groups as $group => $keys):
                $hasList = (bool) array_filter($keys, fn($k) => $questions[$k]['type'] === 'text'); ?>
                <section class="lt-pf-section" aria-labelledby="pf-g-<?= $group ?>">
                    <h2 class="lt-pf-title" id="pf-g-<?= $group ?>"><i class="<?= $groupIcons[$group] ?? 'icofont-info-circle' ?>" aria-hidden="true"></i><?= $t['etsi_c_g_' . $group] ?></h2>
                    <?php if ($hasList): ?><p class="lt-pf-sub"><?= $t['etsi_f_lists_help'] ?></p><?php endif; ?>
                    <div class="lt-pf-grid">
                        <?php foreach ($keys as $key):
                            $def = $questions[$key];
                            $label = $t['etsi_ql_' . $key];
                            $when = isset($def['when']) ? ' data-pf-when="' . e(json_encode($def['when'])) . '"' : '';
                            $describe = $help($key) !== '' ? ' aria-describedby="pf-' . $key . '-help"' : '';
                            switch ($def['type']):
                                case 'number': ?>
                                    <div class="lt-pf-field" data-pf-field="<?= $key ?>"<?= $when ?>>
                                        <label for="pf-<?= $key ?>"><?= $label ?><?php if (isset($t['etsi_qu_' . $key])): ?> <span class="lt-pf-unit">(<?= $t['etsi_qu_' . $key] ?>)</span><?php endif; ?><?= $badge($key) ?></label>
                                        <input type="number" id="pf-<?= $key ?>" name="<?= $key ?>" class="form-control<?= $invalid($key) ?>" value="<?= e($value($key)) ?>"
                                               required data-rule="number" data-min="<?= $def['min'] ?>" data-max="<?= $def['max'] ?>" min="<?= $def['min'] ?>" max="<?= $def['max'] ?>"
                                               <?= $def['decimal'] ? 'data-decimal step="0.1" inputmode="decimal"' : 'step="1" inputmode="numeric"' ?><?= $describe ?>>
                                        <?php if (isset($errors[$key])): ?><div class="invalid-feedback"><?= e($errors[$key]) ?></div><?php endif; ?>
                                        <?php if ($help($key) !== ''): ?><small class="lt-pf-help" id="pf-<?= $key ?>-help"><?= $help($key) ?></small><?php endif; ?>
                                    </div>
                                    <?php break;
                                case 'time': ?>
                                    <div class="lt-pf-field" data-pf-field="<?= $key ?>"<?= $when ?>>
                                        <label for="pf-<?= $key ?>"><?= $label ?></label>
                                        <input type="time" id="pf-<?= $key ?>" name="<?= $key ?>" class="form-control<?= $invalid($key) ?>" value="<?= e($value($key)) ?>" required data-rule="time"<?= $describe ?>>
                                        <?php if (isset($errors[$key])): ?><div class="invalid-feedback"><?= e($errors[$key]) ?></div><?php endif; ?>
                                        <?php if ($help($key) !== ''): ?><small class="lt-pf-help" id="pf-<?= $key ?>-help"><?= $help($key) ?></small><?php endif; ?>
                                    </div>
                                    <?php break;
                                case 'choice':
                                    $labels = array_map(fn($o) => $t['etsi_o_' . $key . '_' . $o] ?? (string) $o, $def['options']);
                                    $wide = mb_strlen(implode('', $labels)) > 30; ?>
                                    <fieldset class="lt-pf-field<?= $wide ? ' lt-pf-wide' : '' ?><?= $invalid($key) ?>" data-pf-field="<?= $key ?>" data-pf-required<?= $when ?><?= $describe ?>>
                                        <legend<?= count($keys) === 1 ? ' class="sr-only"' : '' ?>><?= $label ?><?= $badge($key) ?></legend>
                                        <div class="lt-pf-options">
                                            <?php foreach ($def['options'] as $i => $option): ?>
                                                <label class="lt-pf-option">
                                                    <input type="radio" name="<?= $key ?>" value="<?= e((string) $option) ?>"<?= $value($key) === (string) $option ? ' checked' : '' ?>>
                                                    <span><?= $labels[$i] ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <p class="lt-pf-error mb-0" data-pf-error<?= isset($errors[$key]) ? '' : ' hidden' ?>><?= e($errors[$key] ?? '') ?></p>
                                        <?php if ($help($key) !== ''): ?><small class="lt-pf-help" id="pf-<?= $key ?>-help"><?= $help($key) ?></small><?php endif; ?>
                                    </fieldset>
                                    <?php break;
                                case 'text': ?>
                                    <fieldset class="lt-pf-field lt-pf-wide" data-pf-field="<?= $key ?>"<?= $when ?>>
                                        <legend><?= $label ?><?= $badge($key) ?></legend>
                                        <div class="lt-pf-options">
                                            <?php foreach (array_keys($def['answers']) as $option): ?>
                                                <label class="lt-pf-option">
                                                    <input type="checkbox" name="<?= $key ?>[]" value="<?= e($option) ?>"<?= in_array($option, $checked($key), true) ? ' checked' : '' ?><?= $option === 'none' ? ' data-pf-none' : '' ?>>
                                                    <span><?= $t['etsi_o_' . $key . '_' . $option] ?? e($option) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <label class="sr-only" for="pf-<?= $key ?>-autre"><?= $label ?> : <?= $t['etsi_f_other'] ?></label>
                                        <input type="text" id="pf-<?= $key ?>-autre" name="<?= $key ?>_autre" class="form-control lt-pf-other<?= $invalid($key) ?>" maxlength="200" dir="auto"
                                               value="<?= e($value($key . '_autre')) ?>" placeholder="<?= e($t['etsi_f_other']) ?>" data-pf-other="<?= $key ?>">
                                        <?php if (isset($errors[$key])): ?><div class="invalid-feedback"><?= e($errors[$key]) ?></div><?php endif; ?>
                                    </fieldset>
                                    <?php break;
                            endswitch;
                        endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <!-- Durée et préparation -->
            <section class="lt-pf-section" aria-labelledby="pf-g-preparation">
                <h2 class="lt-pf-title" id="pf-g-preparation"><i class="icofont-ui-calendar" aria-hidden="true"></i><?= $t['etsi_f_section_ai'] ?></h2>
                <div class="lt-pf-grid">
                    <div class="lt-pf-field" data-pf-field="duree">
                        <label for="pf-duree"><?= $t['etsi_f_duree'] ?> <span class="lt-pf-unit">(<?= $t['etsi_f_weeks'] ?>)</span></label>
                        <input type="number" id="pf-duree" name="duree" class="form-control<?= $invalid('duree') ?>" value="<?= e($value('duree')) ?>" required
                               data-rule="number" data-min="<?= ProgrammeController::DUREE_MIN ?>" data-max="<?= ProgrammeController::DUREE_MAX ?>"
                               min="<?= ProgrammeController::DUREE_MIN ?>" max="<?= ProgrammeController::DUREE_MAX ?>" step="1" inputmode="numeric" aria-describedby="pf-duree-help">
                        <?php if (isset($errors['duree'])): ?><div class="invalid-feedback"><?= e($errors['duree']) ?></div><?php endif; ?>
                        <small class="lt-pf-help" id="pf-duree-help"><?= $t['etsi_f_duree_help'] ?></small>
                    </div>
                    <div class="lt-pf-field lt-pf-wide">
                        <div class="lt-pf-ai">
                            <?php if ($aiReady): ?>
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="pf-ai" name="ai" value="1"<?= $value('ai') === '1' ? ' checked' : '' ?> aria-describedby="pf-ai-help">
                                    <label class="custom-control-label" for="pf-ai"><?= $t['etsi_f_ai'] ?></label>
                                </div>
                                <small class="lt-pf-help" id="pf-ai-help"><?= $t['etsi_f_ai_help'] ?></small>
                            <?php else: ?>
                                <p class="lt-pf-help my-0"><i class="icofont-info-circle mr-1" aria-hidden="true"></i><?= $t['etsi_f_ai_off'] ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <div class="lt-pf-actions">
                <button type="submit" class="btn btn-main btn-round-full" data-pf-submit><?= $t['etsi_f_submit'] ?></button>
                <p class="lt-note"><i class="icofont-doctor mr-1" aria-hidden="true"></i><?= $t['etsi_coach_disclaimer'] ?></p>
            </div>
        </form>
    </div>
</section>

<!-- Préparation en cours (affiché par etsi-programme-form.js après l'envoi) -->
<div class="lt-pf-loading" data-pf-loading role="status" aria-live="polite" hidden>
    <div class="lt-pf-loading-card">
        <div class="lt-spinner-ring" aria-hidden="true"></div>
        <h2><?= $t['etsi_f_loading_title'] ?></h2>
        <p data-pf-loading-ai><?= $t['etsi_f_loading_text'] ?></p>
    </div>
</div>

<?php require_once LABTRACK_PATH . '/views/front/includes/footer.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/front/js/etsi-programme-form.js')) ?>"></script>
</body>
</html>
