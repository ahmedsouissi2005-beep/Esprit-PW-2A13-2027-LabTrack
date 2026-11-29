<?php
/**
 * config/ai.example.php - modèle de configuration de l'assistant IA (module Analyses sanguines).
 *
 * L'assistant utilise Google Gemini, offre GRATUITE (sans carte bancaire), et rien à installer.
 * Pour l'activer sur votre ordinateur :
 *   1. aistudio.google.com > « Get API key » > créer une clé (compte Google) ;
 *   2. copiez ce fichier sous le nom config/ai.local.php (ce fichier-là n'est JAMAIS publié dans Git) ;
 *   3. collez la clé à la place de la chaîne vide ci-dessous.
 * Autre possibilité : définir la variable d'environnement GEMINI_API_KEY.
 * Sans clé, le module fonctionne sans IA (lecteur de texte, explications du catalogue).
 *
 * Offre gratuite : nombre de requêtes limité par jour, et Google peut conserver et relire ce qui est
 * envoyé pour améliorer ses produits. Pour la démonstration, utilisez des bilans d'exemple.
 * Si Google répond que le modèle n'existe plus, mettez le nom d'un modèle « Flash » de la famille 3 affiché
 * dans AI Studio.
 */
return [
    'api_key' => '',
    'model'   => 'gemini-3-flash-preview',
];
