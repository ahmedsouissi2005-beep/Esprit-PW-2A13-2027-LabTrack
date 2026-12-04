<?php
/**
 * config/import.php
 * Import automatique d'articles depuis plusieurs sources officielles (flux RSS), en français, anglais et arabe.
 *
 * Chaque ligne de 'feeds' décrit UNE source :
 *   nom       : nom affiché dans l'article importé
 *   url       : adresse du flux RSS (https obligatoire)
 *   langue    : fr | ar | en  (langue des articles de ce flux)
 *   source    : oms | ministere | autre   (même règle que le formulaire admin : « oms » exige who.int, « ministere » exige .tn)
 *   hotes     : domaines autorisés pour le flux ET pour les liens des articles
 *   categorie : (facultatif) force la catégorie ; sinon elle est devinée par mots-clés
 *   filtre    : (facultatif) true = n'importer que les articles qui parlent de santé (pour les flux généraux)
 *
 * Un flux qui ne marche pas est simplement ignoré : les autres continuent, et le bouton admin l'indique.
 * Pour ajouter une source : ouvrez son flux dans le navigateur (du XML doit s'afficher), puis ajoutez une ligne.
 */
return [
    'feeds' => [

        // ===================== ANGLAIS =====================
        // CONFIRMÉ : adresse publiée par l'OMS
        ['nom' => 'OMS - actualités', 'url' => 'https://www.who.int/rss-feeds/news-english.xml',
         'langue' => 'en', 'source' => 'oms', 'hotes' => ['who.int']],
        // Même modèle d'adresse que le flux français confirmé : à vérifier dans le navigateur
        ['nom' => 'ONU Info - Santé', 'url' => 'https://news.un.org/feed/subscribe/en/news/topic/health/feed/rss.xml',
         'langue' => 'en', 'source' => 'autre', 'hotes' => ['un.org']],

        // ===================== FRANÇAIS =====================
        // CONFIRMÉ (annuaire de flux, vérifié le 30/09/2026)
        ['nom' => 'ONU Info - Santé', 'url' => 'https://news.un.org/feed/subscribe/fr/news/topic/health/feed/rss.xml',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['un.org']],
        // CONFIRMÉS : adresses listées sur la page officielle https://www.santepubliquefrance.fr/rss
        ['nom' => 'Santé publique France - actualités', 'url' => 'https://www.santepubliquefrance.fr/rss/news/1008',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr']],
        ['nom' => 'Santé publique France - diabète', 'url' => 'https://www.santepubliquefrance.fr/rss/1015',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr'], 'categorie' => 'diabete'],
        ['nom' => 'Santé publique France - cancers', 'url' => 'https://www.santepubliquefrance.fr/rss/1016',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr'], 'categorie' => 'cancer'],
        ['nom' => 'Santé publique France - nutrition et activité physique', 'url' => 'https://www.santepubliquefrance.fr/rss/1065',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr'], 'categorie' => 'nutrition'],
        ['nom' => 'Santé publique France - tabac', 'url' => 'https://www.santepubliquefrance.fr/rss/1078',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr'], 'categorie' => 'prevention'],
        ['nom' => 'Santé publique France - vaccination', 'url' => 'https://www.santepubliquefrance.fr/rss/1079',
         'langue' => 'fr', 'source' => 'autre', 'hotes' => ['santepubliquefrance.fr'], 'categorie' => 'prevention'],

        // ===================== ARABE =====================
        // Même modèle d'adresse que le flux français confirmé : à vérifier dans le navigateur
        ['nom' => 'أخبار الأمم المتحدة - الصحة', 'url' => 'https://news.un.org/feed/subscribe/ar/news/topic/health/feed/rss.xml',
         'langue' => 'ar', 'source' => 'autre', 'hotes' => ['un.org']],
        // Flux général arabe, filtré pour ne garder que la santé (au cas où le flux « Santé » ci-dessus n'existerait pas)
        ['nom' => 'أخبار الأمم المتحدة', 'url' => 'https://news.un.org/feed/subscribe/ar/news/all/rss.xml',
         'langue' => 'ar', 'source' => 'autre', 'hotes' => ['un.org'], 'filtre' => true],
    ],

    // Import automatique : UNE FOIS PAR SEMAINE (168 h). Il se lance à la première visite du module
    // (patient ou admin) après ce délai ; le bouton admin relance aussi le compteur.
    // 0 = pas d'import automatique (il reste le bouton admin et le script import_articles.php)
    'auto_heures' => 168,

    // 0 = les articles importés arrivent en BROUILLON : l'admin les relit puis les publie (contenu santé non vérifié)
    // 1 = publiés tout de suite
    'publie' => 0,

    'max_par_flux'  => 15,  // nombre maximum d'articles ajoutés par flux et par import
    'timeout'       => 5,   // secondes d'attente maximum par flux
    'budget_auto'   => 8,   // secondes maximum pour l'import automatique (une fois par semaine, attente courte)
    'budget_manuel' => 40,  // secondes maximum pour le bouton admin et le script
    'ca_bundle'     => '',  // chemin vers un fichier de certificats si Windows refuse le HTTPS (voir LISEZMOI-IMPORT.md)
];
