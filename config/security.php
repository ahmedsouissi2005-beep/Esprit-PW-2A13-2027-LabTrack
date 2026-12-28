<?php
/**
 * config/security.php
 * Réglages anti-robots de LabTrack (utilisés par config/BotGuard.php, appelé dans index.php).
 *
 * - rate_limits : nombre maximal de requêtes par adresse IP sur une période (secondes).
 *     pages  : valeurs de ?page= concernées ('*' = toutes les pages passant par index.php)
 *     method : 'POST' (envois de formulaire), 'GET' ou 'ANY'
 *   Au-delà : réponse 429 « Trop de requêtes » avec l'en-tête Retry-After.
 * - ai_bots : robots d'IA refusés (403) d'après leur user-agent. Ne bloque que les robots qui
 *   annoncent leur nom ; les autres relèvent de la limitation de débit et de Cloudflare.
 * - indexable_pages : pages que les moteurs de recherche peuvent indexer ; toutes les autres
 *   reçoivent « X-Robots-Tag: noindex, nofollow ».
 * - trust_cloudflare : à mettre à true SEULEMENT quand le site est servi derrière Cloudflare
 *   (voir docs/CLOUDFLARE.md) : l'IP du visiteur est alors lue dans l'en-tête CF-Connecting-IP,
 *   uniquement si la requête vient d'une adresse de Cloudflare (sinon l'en-tête serait falsifiable).
 */
return [
    'rate_limits' => [
        // Connexion : en plus du blocage d'un compte après 5 erreurs (AuthController), limite par IP
        // contre les essais sur beaucoup de comptes différents (credential stuffing)
        'login'    => ['pages' => ['login'], 'method' => 'POST', 'max' => 20, 'window' => 300],
        'register' => ['pages' => ['register'], 'method' => 'POST', 'max' => 5, 'window' => 600],
        'password' => ['pages' => ['forgot_password', 'reset_password'], 'method' => 'POST', 'max' => 10, 'window' => 900],
        // Carte d'urgence publique (ouverte par le QR code, sans compte)
        'urgence'  => ['pages' => ['urgence'], 'method' => 'ANY', 'max' => 30, 'window' => 60],
        // Appels à l'IA (chaque appel consomme le quota Gemini)
        'ai'       => ['pages' => ['analyse_ai', 'rappel_ai', 'info_ai', 'family_ai_summary', 'etsi_api'],
                       'method' => 'POST', 'max' => 60, 'window' => 60],
        // Toutes les pages : freine l'aspiration du site (un humain reste loin de cette limite)
        'global'   => ['pages' => ['*'], 'method' => 'ANY', 'max' => 600, 'window' => 60],
    ],

    'ai_bots' => [
        'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-Web', 'anthropic-ai',
        'CCBot', 'PerplexityBot', 'Perplexity-User', 'Bytespider', 'Amazonbot', 'meta-externalagent',
        'FacebookBot', 'cohere-ai', 'cohere-training-data-crawler', 'Diffbot', 'YouBot', 'Timpibot',
        'omgili', 'ImagesiftBot', 'Applebot-Extended',
    ],

    'indexable_pages' => ['home', 'login', 'register'],

    'trust_cloudflare' => false,
];
