<?php
/**
 * views/partials/ai_card.php
 * Carte "Assistant IA" commune aux modules (Rappels, Dossier médical, Espace famille).
 * Rien n'est envoyé sans la case d'accord ; le serveur revérifie tout (AiUsage::precheck).
 *
 * Variables : $t, $csrfToken, $aiCard = [
 *   'action' => URL du POST,            'hidden' => [nom => valeur],
 *   'title', 'help'                     textes de la carte,
 *   'text' => bool, 'textLabel', 'placeholder', 'value'   zone de texte (+ micro si 'mic'),
 *   'file' => bool, 'fileLabel'         photo / PDF,
 *   'button', 'busy', 'consent'         bouton, texte d'attente, case d'accord,
 *   'left' => demandes restantes aujourd'hui, 'id' => identifiant unique de la carte ]
 */
$c = $aiCard;
$id = $c['id'] ?? 'ai';
?>
<link rel="stylesheet" href="<?= e(asset('assets/css/ai.css')) ?>">
<section class="lt-card lt-ai-card mb-4" aria-labelledby="<?= e($id) ?>Title">
    <h2 class="lt-ai-title" id="<?= e($id) ?>Title"><span class="lt-ai-badge">IA</span> <?= e($c['title']) ?></h2>
    <p class="lt-ai-help mb-2"><?= e($c['help']) ?></p>
    <form class="lt-ai-form" method="POST" action="<?= e($c['action']) ?>" <?= !empty($c['file']) ? 'enctype="multipart/form-data"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <?php foreach ($c['hidden'] ?? [] as $name => $value): ?>
            <input type="hidden" name="<?= e($name) ?>" value="<?= e((string) $value) ?>">
        <?php endforeach; ?>

        <?php if (!empty($c['text'])): ?>
            <label for="<?= e($id) ?>Text" class="lt-ai-label"><?= e($c['textLabel']) ?></label>
            <div class="lt-ai-input">
                <textarea id="<?= e($id) ?>Text" name="ai_text" class="form-control" rows="2" maxlength="500"
                          placeholder="<?= e($c['placeholder'] ?? '') ?>"><?= e($c['value'] ?? '') ?></textarea>
                <?php if (!empty($c['mic'])): ?>
                    <button type="button" class="lt-ai-mic" data-ai-mic="<?= e($id) ?>Text" hidden
                            data-lang="<?= e(['fr' => 'fr-FR', 'en' => 'en-US', 'ar' => 'ar-TN'][$lang ?? 'fr'] ?? 'fr-FR') ?>"
                            data-listening="<?= e($t['ai_mic_listening']) ?>" title="<?= e($t['ai_mic']) ?>" aria-label="<?= e($t['ai_mic']) ?>">
                        <i class="icofont-mic" aria-hidden="true"></i>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($c['file'])): ?>
            <span class="lt-ai-label mt-3"><?= e($c['fileLabel']) ?></span>
            <!-- Champ fichier natif masqué (mais accessible) : on clique sur le bouton, le nom du fichier s'affiche -->
            <div class="lt-ai-file" data-ai-file>
                <input type="file" id="<?= e($id) ?>File" name="ai_file" class="lt-ai-file-input" accept="image/jpeg,image/png,image/webp,application/pdf">
                <label for="<?= e($id) ?>File" class="lt-ai-file-btn">
                    <i class="icofont-camera" aria-hidden="true"></i><span><?= e($t['ai_file_choose']) ?></span>
                </label>
                <span class="lt-ai-file-name" data-empty="<?= e($t['ai_file_none']) ?>"><?= e($t['ai_file_none']) ?></span>
                <button type="button" class="lt-ai-file-clear" hidden title="<?= e($t['ai_file_remove']) ?>" aria-label="<?= e($t['ai_file_remove']) ?>">
                    <i class="icofont-close" aria-hidden="true"></i>
                </button>
            </div>
            <small class="lt-ai-file-hint"><?= e($t['ai_file_hint']) ?></small>
        <?php endif; ?>

        <label class="lt-ai-consent">
            <input type="checkbox" name="ai_consent" value="1" required>
            <span><?= e($c['consent']) ?></span>
        </label>
        <div class="d-flex flex-wrap align-items-center mt-2" style="gap:12px">
            <button type="submit" class="btn btn-main btn-round-full btn-sm" data-ai-busy="<?= e($c['busy']) ?>">
                <i class="icofont-magic mr-1" aria-hidden="true"></i><?= e($c['button']) ?>
            </button>
            <small class="text-muted">
    <?= e(sprintf($t['an_ai_left'] ?? 'Demandes restantes : %d', (int) ($c['left'] ?? 0))) ?>
</small>
        </div>
        <p class="lt-ai-disclaimer mb-0"><?= e($t['ai_disclaimer']) ?></p>
    </form>
</section>
<script src="<?= e(asset('assets/js/ai-assist.js')) ?>"></script>
