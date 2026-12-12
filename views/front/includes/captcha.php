<?php
/**
 * views/front/includes/captcha.php
 * Widget Cloudflare Turnstile, à inclure dans un formulaire (connexion, inscription).
 * N'affiche rien si le captcha n'est pas configuré (config/captcha.local.php absent).
 * Le widget ajoute lui-même le champ caché cf-turnstile-response, vérifié par Captcha::verify().
 */
if (!Captcha::isEnabled()) {
    return;
}
?>
<div class="form-group lt-captcha mt-3">
    <div class="cf-turnstile" data-sitekey="<?= e(Captcha::siteKey()) ?>" data-language="<?= e($lang) ?>" data-theme="light"></div>
</div>
<script src="<?= e(Captcha::SCRIPT_URL) ?>" async defer></script>
