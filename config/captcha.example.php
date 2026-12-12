<?php
/**
 * config/captcha.example.php
 * Modèle de configuration du captcha Cloudflare Turnstile (pages de connexion et d'inscription).
 *
 * 1. Copier ce fichier en config/captcha.local.php (ignoré par Git : jamais publié).
 * 2. Clés de production : dash.cloudflare.com > Turnstile > « Add widget »
 *    (ajouter le domaine du site, et "localhost" pour les essais sur votre ordinateur),
 *    puis copier la "Site Key" et la "Secret Key" ci-dessous.
 * 3. Pour essayer sans compte Cloudflare, utiliser les clés de TEST officielles déjà écrites
 *    ci-dessous : le widget s'affiche et la vérification réussit toujours.
 *
 * Sans config/captcha.local.php, le captcha est désactivé.
 */
return [
    'site_key'   => '1x00000000000000000000AA',            // clé de test Cloudflare : toujours valide
    'secret_key' => '1x0000000000000000000000000000000AA', // clé de test Cloudflare : toujours valide
];
