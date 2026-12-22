<?php
/**
 * views/front/etsi/etsi_assistant.php
 * Assistant What-If : historique des conversations (colonne de gauche, tiroir sur mobile), conversation,
 * zone de saisie. Tout l'affichage dynamique est fait par assets/front/js/etsi-assistant.js, qui appelle
 * l'API index.php?page=etsi_api (même site, jeton CSRF dans l'en-tête X-CSRF-Token).
 * Avant le premier message, l'utilisateur accepte l'envoi de ses messages à Google Gemini (carte d'accord).
 * À l'ouverture, un écran de bienvenue demande la langue (français, anglais, arabe) avant d'afficher la conversation
 * (assets/front/js/etsi-lang-gate.js) ; un menu de l'en-tête change la langue sans perdre la conversation.
 * Le bouton micro dicte un message (assets/front/js/etsi-voice.js) : le texte reconnu arrive dans la zone de saisie.
 * Variables : $i18n (textes du JavaScript), $configured (clé Gemini présente), $consent, $openId, $messageMax, $voiceMax
 */
$examples = ['etsi_ai_ex_1', 'etsi_ai_ex_2', 'etsi_ai_ex_3', 'etsi_ai_ex_4', 'etsi_ai_ex_5', 'etsi_ai_ex_6'];
// Langues de l'assistant : chacune écrite dans sa propre langue ; « code » remplace le drapeau là où le système
// ne sait pas dessiner les drapeaux en emoji (Windows : ils s'affichent en lettres)
$languages = [
    'fr' => ['flag' => '🇫🇷', 'code' => 'FR', 'name' => 'Français'],
    'en' => ['flag' => '🇬🇧', 'code' => 'EN', 'name' => 'English'],
    'ar' => ['flag' => '🇸🇦', 'code' => 'ع', 'name' => 'العربية'],
];
$backQuery = $openId > 0 ? 'id=' . (int) $openId : '';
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

<section class="page-title bg-1 lt-wi-hero" data-wi-hero>
    <div class="overlay"></div>
    <div class="container">
        <div class="row">
            <div class="col-md-12">
                <div class="block text-center">
                    <!-- À l'ouverture : le titre s'écrit comme au clavier, puis le reste apparaît en ombre (etsi-hero.js) -->
                    <span class="text-white lt-hero-shadow" data-wi-shadow><?= $t['mod_etsi'] ?></span>
                    <h1 class="mb-2 text-lg" data-wi-type><?= $t['etsi_ai_title'] ?></h1>
                    <p class="lt-hero-intro lt-hero-shadow mb-0" data-wi-shadow><?= $t['etsi_ai_intro'] ?></p>
                </div>
            </div>
        </div>
    </div>
</section>
<script src="<?= e(asset('assets/front/js/etsi-hero.js')) ?>"></script><!-- tout de suite, avant l'affichage du reste de la page -->

<section class="section lt-wi-section">
    <div class="container">
        <?php require LABTRACK_PATH . '/views/front/etsi/module_nav.php'; ?>

        <!-- Écran de bienvenue : choix de la langue, affiché seul ; la conversation apparaît après le choix -->
        <section class="lt-ai-gate" data-ai-gate aria-labelledby="lt-ai-gate-title" data-lang="<?= e($lang) ?>">
            <form class="lt-ai-gate-card" method="POST" action="index.php?page=set_lang" data-ai-lang-form>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="back" value="etsi">
                <input type="hidden" name="back_query" value="<?= e($backQuery) ?>">
                <span class="lt-ai-gate-icon" aria-hidden="true"><i class="icofont-doctor-alt"></i></span>
                <h2 id="lt-ai-gate-title"><?= $t['etsi_ai_gate_title'] ?></h2>
                <p class="lt-ai-gate-text"><?= $t['etsi_ai_gate_text'] ?></p>
                <div class="lt-ai-gate-langs" role="group" aria-label="<?= e($t['etsi_ai_gate_label']) ?>">
                    <?php foreach ($languages as $code => $l): ?>
                        <button type="submit" name="langue" value="<?= $code ?>" class="lt-ai-gate-btn<?= $lang === $code ? ' is-current' : '' ?>"
                                lang="<?= $code ?>" data-ai-lang="<?= $code ?>">
                            <span class="lt-ai-flag" aria-hidden="true"><?= $l['flag'] ?></span><span class="lt-ai-code" aria-hidden="true"><?= $l['code'] ?></span>
                            <span class="lt-ai-gate-name"><?= $l['name'] ?></span>
                            <i class="icofont-rounded-right lt-ai-gate-arrow" aria-hidden="true"></i>
                        </button>
                    <?php endforeach; ?>
                </div>
                <p class="lt-ai-gate-hint"><i class="icofont-microphone" aria-hidden="true"></i><?= $t['etsi_ai_gate_hint'] ?></p>
            </form>
        </section>

        <div class="lt-ai is-gated" id="lt-ai"
             data-api="index.php?page=etsi_api"
             data-csrf="<?= e($csrfToken) ?>"
             data-i18n="<?= e(json_encode($i18n, JSON_UNESCAPED_UNICODE)) ?>"
             data-configured="<?= $configured ? '1' : '0' ?>"
             data-consent="<?= $consent ? '1' : '0' ?>"
             data-open="<?= (int) $openId ?>"
             data-max="<?= (int) $messageMax ?>"
             data-voice-max="<?= (int) $voiceMax ?>">

            <!-- Historique des conversations -->
            <aside class="lt-ai-side" id="lt-ai-side" aria-labelledby="lt-ai-history-title" data-ai-side>
                <div class="lt-ai-side-head">
                    <button type="button" class="btn btn-main btn-round-full lt-ai-new" data-ai-new>
                        <i class="icofont-plus" aria-hidden="true"></i><span><?= $t['etsi_ai_new'] ?></span>
                    </button>
                    <button type="button" class="lt-ai-icon lt-ai-side-close" data-ai-close-side aria-label="<?= e($t['etsi_ai_close_history']) ?>">
                        <i class="icofont-close-line" aria-hidden="true"></i>
                    </button>
                </div>
                <h2 class="lt-ai-side-title" id="lt-ai-history-title"><i class="icofont-history" aria-hidden="true"></i><?= $t['etsi_ai_history'] ?></h2>
                <ul class="lt-ai-list" data-ai-list></ul>
                <p class="lt-ai-list-empty" data-ai-list-empty><?= $t['etsi_ai_history_empty'] ?></p>
                <div class="lt-ai-side-foot">
                    <p><i class="icofont-lock" aria-hidden="true"></i><?= $t['etsi_ai_privacy'] ?></p>
                    <button type="button" class="btn btn-link p-0 lt-ai-withdraw" data-ai-withdraw<?= $consent ? '' : ' hidden' ?>><?= $t['etsi_ai_withdraw'] ?></button>
                </div>
            </aside>
            <div class="lt-ai-backdrop" data-ai-backdrop hidden></div>

            <!-- Conversation -->
            <section class="lt-ai-main" aria-labelledby="lt-ai-conv-title">
                <header class="lt-ai-head">
                    <button type="button" class="lt-ai-icon lt-ai-menu" data-ai-open-side aria-controls="lt-ai-side" aria-expanded="false"
                            aria-label="<?= e($t['etsi_ai_open_history']) ?>">
                        <i class="icofont-navigation-menu" aria-hidden="true"></i>
                    </button>
                    <span class="lt-ai-avatar" aria-hidden="true"><i class="icofont-doctor-alt"></i></span>
                    <div class="lt-ai-head-text">
                        <h2 id="lt-ai-conv-title" data-ai-title><?= $t['etsi_ai_name'] ?></h2>
                        <small><?= $t['etsi_ai_status'] ?></small>
                    </div>
                    <!-- Langue de l'assistant : la conversation ouverte est gardée (?id=) -->
                    <div class="lt-ai-langmenu" data-ai-langmenu>
                        <button type="button" class="lt-ai-icon lt-ai-lang-btn" data-ai-langmenu-btn aria-haspopup="true" aria-expanded="false"
                                aria-controls="lt-ai-langmenu-list" aria-label="<?= e($t['etsi_ai_lang_menu']) ?>" title="<?= e($t['etsi_ai_lang_menu']) ?>">
                            <i class="icofont-globe" aria-hidden="true"></i><span class="lt-ai-lang-code"><?= strtoupper(e($lang)) ?></span>
                        </button>
                        <form class="lt-ai-langmenu-list" id="lt-ai-langmenu-list" method="POST" action="index.php?page=set_lang" data-ai-lang-form data-ai-langmenu-list hidden>
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="back" value="etsi">
                            <input type="hidden" name="back_query" value="<?= e($backQuery) ?>">
                            <?php foreach ($languages as $code => $l): ?>
                                <button type="submit" name="langue" value="<?= $code ?>" class="lt-ai-langmenu-item<?= $lang === $code ? ' is-current' : '' ?>"
                                        lang="<?= $code ?>" data-ai-lang="<?= $code ?>"<?= $lang === $code ? ' aria-current="true"' : '' ?>>
                                    <span class="lt-ai-flag" aria-hidden="true"><?= $l['flag'] ?></span><span class="lt-ai-code" aria-hidden="true"><?= $l['code'] ?></span><span><?= $l['name'] ?></span>
                                    <?php if ($lang === $code): ?><i class="icofont-check lt-ai-langmenu-check" aria-hidden="true"></i><?php endif; ?>
                                </button>
                            <?php endforeach; ?>
                        </form>
                    </div>
                    <button type="button" class="lt-ai-icon lt-ai-delete" data-ai-delete hidden aria-label="<?= e($t['etsi_ai_delete']) ?>" title="<?= e($t['etsi_ai_delete']) ?>">
                        <i class="icofont-ui-delete" aria-hidden="true"></i>
                    </button>
                </header>

                <div class="lt-ai-log" data-ai-log role="log" aria-live="polite" aria-labelledby="lt-ai-conv-title" tabindex="0">
                    <div class="lt-ai-welcome" data-ai-welcome>
                        <!-- Message de bienvenue, dans la langue choisie -->
                        <div class="lt-ai-msg is-assistant lt-ai-greeting">
                            <span class="lt-ai-avatar" aria-hidden="true"><i class="icofont-doctor-alt"></i></span>
                            <div class="lt-ai-body">
                                <div class="lt-ai-answer">
                                    <?php foreach (explode("\n", $t['etsi_ai_greeting']) as $line): ?>
                                        <p><?= e($line) ?></p>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <p class="lt-ai-examples-title"><?= $t['etsi_ai_examples'] ?></p>
                        <div class="lt-ai-examples">
                            <?php foreach ($examples as $key): ?>
                                <button type="button" class="lt-ai-chip" data-ai-example><?= e($t[$key]) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <?php if (!$configured): ?>
                    <div class="lt-ai-notice" role="status">
                        <i class="icofont-info-circle" aria-hidden="true"></i>
                        <div><strong><?= $t['etsi_ai_off_title'] ?></strong><p><?= $t['etsi_ai_off_text'] ?></p></div>
                    </div>
                <?php endif; ?>

                <!-- Accord avant le premier envoi à Google Gemini -->
                <form class="lt-ai-consent" data-ai-consent<?= $consent || !$configured ? ' hidden' : '' ?>>
                    <h3><i class="icofont-lock" aria-hidden="true"></i><?= $t['etsi_ai_consent_title'] ?></h3>
                    <p><?= $t['etsi_ai_consent_intro'] ?></p>
                    <ul>
                        <li><?= $t['etsi_ai_consent_1'] ?></li>
                        <li><?= $t['etsi_ai_consent_2'] ?></li>
                        <li><?= $t['etsi_ai_consent_3'] ?></li>
                        <li><?= $t['etsi_ai_consent_4'] ?></li>
                    </ul>
                    <label class="lt-ai-consent-check">
                        <input type="checkbox" required data-ai-consent-check>
                        <span><?= $t['etsi_ai_consent_check'] ?></span>
                    </label>
                    <button type="submit" class="btn btn-main btn-round-full" disabled data-ai-consent-btn><?= $t['etsi_ai_consent_btn'] ?></button>
                </form>

                <!-- Dictée : état de l'enregistrement (écoute, durée, niveau sonore, annulation) puis de la conversion -->
                <div class="lt-ai-voice" data-ai-voice hidden>
                    <span class="lt-ai-voice-dot" aria-hidden="true"></span>
                    <span class="lt-ai-voice-label" data-ai-voice-label role="status" aria-live="polite"></span>
                    <span class="lt-ai-voice-wave" data-ai-voice-wave aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                    <span class="lt-ai-voice-time" data-ai-voice-time aria-hidden="true">0:00</span>
                    <button type="button" class="lt-ai-voice-cancel" data-ai-voice-cancel aria-label="<?= e($t['etsi_ai_mic_cancel']) ?>" title="<?= e($t['etsi_ai_mic_cancel']) ?>">
                        <i class="icofont-close-line" aria-hidden="true"></i>
                    </button>
                    <small class="lt-ai-voice-note"><i class="icofont-lock" aria-hidden="true"></i><?= $t['etsi_ai_voice_note'] ?></small>
                </div>
                <p class="lt-ai-voice-msg" data-ai-voice-msg role="status" aria-live="polite" hidden></p>

                <form class="lt-ai-composer" data-ai-form<?= $consent && $configured ? '' : ' hidden' ?>>
                    <label class="sr-only" for="lt-ai-text"><?= $t['etsi_ai_message'] ?></label>
                    <textarea id="lt-ai-text" rows="1" maxlength="<?= (int) $messageMax ?>" dir="auto" enterkeyhint="send"
                              placeholder="<?= e($t['etsi_ai_placeholder']) ?>" data-ai-text></textarea>
                    <button type="button" class="lt-ai-mic" data-ai-mic hidden aria-pressed="false"
                            aria-label="<?= e($t['etsi_ai_mic_start']) ?>" title="<?= e($t['etsi_ai_mic_start']) ?>">
                        <i class="icofont-microphone" aria-hidden="true"></i>
                    </button>
                    <button type="submit" class="lt-ai-send" data-ai-send disabled aria-label="<?= e($t['etsi_ai_send']) ?>" title="<?= e($t['etsi_ai_send']) ?>">
                        <i class="icofont-paper-plane" aria-hidden="true"></i>
                    </button>
                </form>
                <p class="lt-ai-foot">
                    <span class="lt-ai-hint"><?= $t['etsi_ai_enter_hint'] ?></span>
                    <span class="lt-ai-count" data-ai-count hidden></span>
                    <span><i class="icofont-first-aid-alt" aria-hidden="true"></i><?= $t['etsi_ai_disclaimer'] ?></span>
                </p>
                <noscript><p class="alert alert-warning m-3"><?= $t['etsi_ai_noscript'] ?></p></noscript>
            </section>
        </div>
    </div>
</section>

<?php require_once LABTRACK_PATH . '/views/front/includes/footer.php'; ?>
<?php require_once LABTRACK_PATH . '/views/front/includes/scripts.php'; ?>
<script src="<?= e(asset('assets/front/js/etsi-lang-gate.js')) ?>"></script>
<script src="<?= e(asset('assets/front/js/etsi-assistant.js')) ?>"></script>
<script src="<?= e(asset('assets/front/js/etsi-voice.js')) ?>"></script>
</body>
</html>
