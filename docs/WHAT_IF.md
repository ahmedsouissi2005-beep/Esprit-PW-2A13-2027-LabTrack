# Module 5 — « Et si… » (What If) · Anticiper

Module de LabTrack qui répond aux questions « Et si… » sur la santé : arrêter un traitement, une tension qui monte,
un nouveau régime, un symptôme ignoré, deux médicaments pris ensemble… Il comprend :

- un **assistant conversationnel** relié à **Google Gemini** (offre gratuite), qui analyse les conséquences possibles,
  les risques et les précautions, en français, en anglais ou en arabe (langue choisie à l'ouverture), au clavier ou
  par la voix (dictée) ;
- un **programme bien-être personnalisé** (repas, sport, sommeil, hydratation, tabac) avec son suivi au quotidien ;
- un **backoffice** pour l'administrateur : état de Gemini, chiffres globaux et catalogue d'aliments.

Responsable du module : **Yassine**. Ses fichiers sont rangés dans les dossiers communs du projet, comme ceux des
autres modules (voir [Fichiers du module](#5-fichiers-du-module)) ; le reste du projet n'a reçu que quelques lignes
de branchement (voir [Fichiers communs modifiés](#6-fichiers-communs-modifiés)).

> **Pas de diagnostic.** L'assistant donne des informations générales. Il ne pose jamais de diagnostic, ne prescrit
> rien et n'encourage jamais à arrêter, réduire ou changer un traitement sans avis médical. En cas d'urgence possible
> (douleur dans la poitrine, signes d'AVC, détresse respiratoire…), il commence sa réponse par l'appel au **SAMU (190)**.

## Sommaire

1. [Fonctionnalités](#1-fonctionnalités)
2. [Installer et configurer Gemini](#2-installer-et-configurer-gemini)
3. [Données médicales, sécurité et confidentialité](#3-données-médicales-sécurité-et-confidentialité)
4. [Architecture](#4-architecture)
5. [Fichiers du module](#5-fichiers-du-module)
6. [Fichiers communs modifiés](#6-fichiers-communs-modifiés)
7. [Base de données](#7-base-de-données)
8. [Routes](#8-routes)
9. [Tests](#9-tests)
10. [Dépannage](#10-dépannage)

---

## 1. Fonctionnalités

### Assistant What-If (menu « Et si… »)

| Fonction | Détail |
|---|---|
| Choix de la langue | À chaque ouverture de l'assistant, un écran de bienvenue demande d'abord la langue de la conversation (🇫🇷 Français, 🇬🇧 English, 🇸🇦 العربية ; la langue actuelle est présélectionnée). La conversation n'apparaît qu'après ce choix, jamais en même temps que l'écran, avec un message de bienvenue dans la langue choisie. Un menu discret dans l'en-tête de la conversation (globe et code de la langue) change la langue à tout moment sans perdre la conversation : la page passe par le changement de langue commun du site (`set_lang`, jeton CSRF), revient sur la même conversation (`?id=`), de droite à gauche en arabe, et les réponses suivantes arrivent dans la nouvelle langue. Le sélecteur de langue du haut de page fait de même. Windows n'affiche pas les drapeaux en emoji : une pastille avec le code de la langue (FR, EN, ع) les remplace alors. |
| Conversation libre | L'utilisateur écrit (ou dicte) comme il parle : fautes de frappe, abréviations, accents manquants, phrases incomplètes, mélange de langues ou dialecte tunisien, en écriture arabe ou en lettres latines. L'assistant comprend chaque message mais répond toujours dans la langue choisie (français, anglais ou arabe standard simple), même si le message est écrit dans une autre langue : le serveur impose cette langue à Gemini pour la réponse, ses titres, le titre de la conversation, les faits retenus et les suggestions. |
| Dictée vocale | Bouton micro à côté du bouton d'envoi : un clic lance l'enregistrement, un second clic l'arrête. Le texte reconnu est placé dans la zone de saisie, à l'endroit du curseur, pour être relu et corrigé : **il n'est jamais envoyé automatiquement**. La voix est transcrite dans la langue réellement parlée (français, anglais ou arabe, reconnue automatiquement, même si ce n'est pas la langue de la conversation ou si elle change en cours de phrase), **sans traduction** ; l'arabe et le dialecte tunisien sont toujours écrits en lettres arabes, même à voix basse, et dans une phrase qui mélange les langues chaque partie reste dans la sienne. Pendant l'enregistrement : « Écoute en cours… », niveau du micro, durée, avertissement après un long silence, bouton Annuler (ou Échap) ; ensuite : « Conversion de la voix en texte… ». 60 secondes au plus (arrêt automatique, avec un message). Si la langue parlée n'est ni le français, ni l'anglais, ni l'arabe, le texte est placé quand même, avec un avertissement. Chaque problème est expliqué dans la langue choisie (micro refusé, absent ou déjà utilisé, navigateur non compatible, enregistrement vide, hors connexion, format non pris en charge, échec de la transcription, limite atteinte) ; la saisie au clavier reste toujours possible. |
| Mémoire de la conversation | Les 20 derniers messages repartent vers Gemini comme une vraie conversation, avec la liste des faits retenus (âge, traitements, valeurs mesurées, scénario en cours…, 12 au plus) que Gemini met à jour à chaque réponse. L'assistant comprend « et si je l'arrête ? » et ne redemande pas ce qui a déjà été dit. |
| Analyse « Et si… » | Pour une vraie question « Et si… », réponse en six parties : compréhension de la situation, conséquences possibles (court et long terme), risques, facteurs qui changent la situation, précautions, conclusion, avec des titres fixes dans chaque langue. Une réponse mal mise en forme est corrigée avant l'enregistrement (titre collé au texte, titre dans une autre langue que le texte ou avec une lettre de travers, mot glissé dans une autre écriture comme l'hébreu ou le cyrillique). Ce qui est établi est séparé de ce qui est possible ou incertain ; un petit tableau compare deux scénarios si besoin. |
| Questions de précision | Si une information change vraiment la réponse (quel médicament, quelle dose, depuis quand…), l'assistant pose 2 ou 3 questions courtes, en donnant si possible une première réponse générale. |
| Longueur adaptée | Une salutation ou une question simple reçoit quelques phrases ; une analyse reçoit une réponse structurée. |
| Urgence | Réponse marquée « urgente » (bandeau rouge), conversation signalée, appel au SAMU (190) en premier. |
| Historique | Les 50 conversations les plus récentes, avec un titre choisi automatiquement ; reprise d'une conversation, suppression, nouvelle conversation. |
| Confort | Indicateur « réflexion » (message plus précis après 9 s puis 30 s), suggestions de questions, copie d'une réponse, bouton « Réessayer » avec le délai d'attente, compteur de 2 000 caractères, Entrée pour envoyer et Maj + Entrée pour aller à la ligne. |
| Affichage | Charte graphique de LabTrack, responsive (historique dans un tiroir sur mobile), arabe de droite à gauche, y compris l'écran de langue, le menu et la barre de dictée. Les réponses en Markdown (titres, gras, listes, tableaux) sont affichées sans jamais interpréter de HTML. |
| Accord préalable | Avant le premier message, l'utilisateur accepte l'envoi de ses messages à Google Gemini, et de sa voix s'il utilise le micro (informations sur l'offre gratuite, aucune donnée d'identité, service réservé aux 18 ans et plus). Il peut retirer son accord à tout moment. Le texte de l'accord est versionné : l'ajout de la dictée en a fait la version 2, que les utilisateurs ayant accepté la version 1 acceptent à nouveau. |

> **Langues de la dictée.** Google ne publie pas la liste des langues que Gemini reconnaît à l'oral : l'arabe n'y est
> pas nommé, le dialecte tunisien non plus. Lors des essais avec la vraie clé, le
> français, l'anglais et l'arabe standard ont été transcrits fidèlement, sans traduction. Le dialecte tunisien a
> demandé deux règles de plus dans les consignes : sans elles, Gemini l'écrivait en lettres latines quand la voix était
> faible, et traduisait en français, trois fois sur quatre, la fin tunisienne d'une phrase commencée en français. Avec
> ces règles, il reste en lettres arabes, mais cette fin de phrase a encore été traduite une fois sur six. Ces essais
> ont été faits avec des voix de synthèse, pas avec une vraie voix humaine ni un vrai micro : le dialecte tunisien, un
> accent marqué ou du bruit peuvent donner un texte moins exact, que l'utilisateur corrige avant l'envoi.

### Mon programme bien-être

| Fonction | Détail |
|---|---|
| Formulaire | 28 questions en 7 groupes (profil, objectif, sommeil, habitudes, sport, alimentation, santé) et une durée de 4 à 26 semaines. Les questions qui ne s'appliquent pas sont masquées (grossesse, nombre de cigarettes…). Âge, allergies, maladies chroniques et traitements sont proposés depuis le dossier médical (lecture seule), avec un badge. |
| Estimations | Calculées par PHP (`CoachCalculator`) : énergie, protéines, glucides, lipides, eau, horaires d'hydratation, sommeil, signaux de prudence. |
| Préparation | Si l'utilisateur le demande et que Gemini est configuré : rédaction par Gemini (JSON imposé par un schéma), puis vérification par PHP (7 jours, nombre de semaines, calories à 10 % près, aliments à éviter) avec une seconde chance pour corriger. Sinon, ou si Gemini ne répond pas : programme construit par les règles de LabTrack (`CoachRuleGenerator`), avec la même structure. 5 programmes Gemini au plus par compte et par 24 heures. |
| Suivi | Étapes de chaque semaine à cocher, journée d'aujourd'hui (poids, eau, sommeil, séances, humeur, note), corrigeable jusqu'à minuit, pendant la période du programme. |
| Impression | Version imprimable du programme (ou PDF depuis le navigateur). |
| Détails d'un repas | « Voir détails » joue la préparation du repas : les ingrédients apparaissent avec leur photo, se rassemblent dans la poêle (ou sur la planche pour le petit-déjeuner et la collation), puis le plat est servi avec ses calories, ses protéines et ses portions, telles qu'elles sont enregistrées. Boutons « Passer » et « Revoir » ; plat affiché directement si le système demande moins d'animations. |
| Fin du programme | Après son dernier jour, le programme est terminé : encadré « Programme terminé » avec son bilan (semaines cochées, jours suivis, séances, poids de départ et de fin) et un bouton « Commencer un nouveau programme ». Le formulaire s'ouvre alors pré-rempli avec les réponses du programme terminé et la dernière pesée du suivi (`?from=`, seulement pour un programme du compte). Plus aucune semaine n'est « en cours ». |
| Journal | Les programmes terminés restent consultables dans « Journal de mes programmes », une ligne de bilan par programme, du plus récent au plus ancien. Ils sont en lecture seule : la saisie du jour est fermée et les étapes ne se cochent plus (refusé aussi par le serveur). |

### Backoffice (administrateur)

- État de Gemini : clé présente ou non, modèle utilisé.
- Assistant : conversations, comptes, questions, urgences signalées, appels des dernières 24 heures, erreurs par code,
  temps de réponse moyen. **Jamais le contenu des conversations.**
- Programmes : nombre de programmes et de comptes, programmes préparés avec Gemini, durée moyenne, jours suivis,
  objectifs choisis. **Jamais les réponses au formulaire ni le suivi des patients.**
- Catalogue d'aliments utilisé par les programmes : catégories et aliments (ajout, modification, suppression,
  recherche, filtre, tri, activation).

---

## 2. Installer et configurer Gemini

### Prérequis

- XAMPP avec PHP 8.1 ou plus récent (testé avec PHP 8.2) et l'extension **curl** (activée par défaut dans XAMPP).
- MySQL ou MariaDB avec la base `labtrack` du projet. Les tables du module sont créées et mises à jour par ses migrations (voir [Base de données](#7-base-de-données)).
- Apache avec les fichiers `.htaccess` autorisés (réglage par défaut de XAMPP).
- Aucune bibliothèque à installer : pas de Composer, pas de SDK. Le module appelle l'API REST de Gemini avec curl.

### Étape 1 : créer une clé (gratuite)

1. Ouvrir <https://aistudio.google.com/apikey> avec un compte Google.
2. Cliquer sur « Create API key ». Aucune carte bancaire n'est demandée pour l'offre gratuite.

### Étape 2 : donner la clé au module

La clé n'est **jamais** écrite dans le code. Le module la cherche dans cet ordre :

| Ordre | Emplacement | Comment faire |
|---|---|---|
| 1 | Variable d'environnement du serveur `GEMINI_API_KEY` | Par exemple `SetEnv GEMINI_API_KEY "votre_cle"` dans la configuration d'Apache, puis redémarrer Apache. |
| 2 | Fichier `config/etsi.env` (recommandé) | Copier `config/etsi.env.example` sous le nom `config/etsi.env`, puis coller la clé après `GEMINI_API_KEY=`. |
| 3 | Clé commune de LabTrack `config/ai.local.php` | Fichier déjà utilisé par le module Analyses (`'api_key' => 'votre_cle'`, modèle : `config/ai.example.php`). Le module « Et si… » s'en sert si les deux premiers emplacements sont vides. |

Pour créer le fichier `config/etsi.env` depuis le dossier du projet :

```powershell
Copy-Item config\etsi.env.example config\etsi.env
```

- Plusieurs clés : `GEMINI_API_KEY=cle1,cle2`. Quand le quota du jour d'une clé est épuisé, la suivante prend le relais.
- `config/etsi.env` et `config/ai.local.php` sont exclus de Git (`.gitignore` du projet). Apache refuse de servir
  `config/etsi.env` et tous les fichiers cachés, PHP, SQL et Markdown du module (`config/.htaccess`).
- Ne jamais mettre de clé dans `config/etsi.env.example`, dans le code ou dans le JavaScript. Ce modèle est publié dans Git
  avec le projet, et le module ne le lit pas : la clé doit aller dans `config/etsi.env`.

### Étape 3 : vérifier

- Backoffice > « Et si… » : bandeau vert « Gemini est configuré (modèle : …) », sinon bandeau orange.
- Côté patient, page « Et si… » : après l'accord, la zone de saisie est disponible. Sans clé, la page explique que
  l'assistant n'est pas encore configuré, et les programmes sont préparés avec les règles de LabTrack.

### Réglages (`config/etsi.env`)

| Réglage | Valeur par défaut | Rôle |
|---|---|---|
| `GEMINI_MODEL` | `gemini-flash-latest` | Modèle principal (alias du dernier modèle Flash de l'offre gratuite). |
| `GEMINI_FALLBACK_MODELS` | `gemini-flash-lite-latest` | Modèles de secours, séparés par des virgules, essayés si le premier est saturé, épuisé ou introuvable. Pour la dictée, ils passent en premier (plus rapides), avec une réflexion minimale ; le modèle principal ne sert qu'en dernier recours. |
| `GEMINI_THINKING_LEVEL` | `low` | Réflexion avant de répondre : `minimal`, `low`, `medium`, `high`, ou `off` (aucun réglage envoyé). |
| `GEMINI_TIMEOUT` | `45` | Délai maximal d'un essai, en secondes (entre 5 et 300). |
| `GEMINI_MAX_OUTPUT_TOKENS` | `8192` | Longueur maximale d'une réponse de l'assistant (entre 512 et 65 536). |
| `WHATIF_MAX_PER_MINUTE` | `5` | Messages par compte et par minute (entre 1 et 60). |
| `WHATIF_MAX_PER_DAY` | `60` | Réponses par compte sur 24 heures (entre 1 et 5 000). |
| `GEMINI_BASE_URL` | API de Google | Réservé aux tests automatiques : seule l'adresse officielle de Google ou une adresse locale (serveur simulé) est acceptée ; toute autre valeur est ignorée. |

**Changer de modèle :** modifier `GEMINI_MODEL` (par exemple `GEMINI_MODEL=gemini-2.5-flash`, la forme
`models/gemini-2.5-flash` est aussi acceptée) et, si besoin, `GEMINI_FALLBACK_MODELS`. Rien d'autre à changer.

### Offre gratuite : ce qu'il faut savoir

- Google limite le nombre de demandes par minute et par jour, selon le modèle. Le module attend quelques secondes
  quand c'est possible, passe à la clé suivante quand le quota du jour est épuisé, puis au modèle de secours ; sinon
  il affiche un message clair avec le délai avant un nouvel essai.
- Quota du jour épuisé : le module retient la paire modèle + clé jusqu'à l'heure de reprise donnée par Google (24 h
  au plus) et ne l'essaie plus d'ici là ; chaque message part directement vers le modèle suivant, sans attente
  inutile. Ce suivi est gardé dans `whatif_gemini_pauses.json`, dans le dossier temporaire du système (`C:\xampp\tmp`
  avec XAMPP), hors du projet ; il ne contient que des empreintes (SHA-256), jamais la clé. Le supprimer est sans
  risque : le module refait simplement un essai.
- Constaté le 7 décembre 2026 avec une clé gratuite : l'alias `gemini-flash-latest` désignait `gemini-3.8-flash`,
  limité à 20 demandes par jour sur l'offre gratuite et souvent saturé (503) ; toutes les réponses sont alors venues
  du modèle de secours (`gemini-flash-lite-latest`, soit `gemini-3.5-flash-lite`). Ces limites changent souvent : pour
  utiliser directement le modèle léger, il suffit de mettre `GEMINI_MODEL=gemini-flash-lite-latest`.
- Avec l'offre gratuite, Google peut conserver les contenus envoyés (messages et voix) et les faire relire pour
  améliorer ses services. C'est expliqué à l'utilisateur avant son accord, et le module n'envoie jamais son nom, son
  e-mail ni son identifiant.
- L'offre gratuite n'est pas disponible dans toutes les régions : dans ce cas, l'erreur `region` est affichée.

### Comment le module appelle Gemini

- API REST `generateContent`, version `v1beta`, appelée **uniquement par le serveur** (PHP, curl). La clé part dans
  l'en-tête `x-goog-api-key`, jamais dans l'adresse ni dans la page.
- Consignes de l'assistant dans `systemInstruction`, conversation en plusieurs tours (`user` / `model`), réponse JSON
  imposée par `responseSchema` (urgence, réponse, titre, faits retenus, suggestions), réglage `thinkingConfig`.
- Dictée : le navigateur convertit l'enregistrement en WAV (mono, 16 kHz, 16 bits), un format que Gemini accepte, le
  même quel que soit le navigateur, et dont le serveur peut lire la durée. Le serveur le vérifie puis l'envoie dans une
  demande `generateContent`, en pièce jointe audio (`inlineData`, `audio/wav`), avec des consignes de transcription mot
  à mot (ne jamais traduire, résumer ni répondre ; arabe et dialecte tunisien toujours en lettres arabes, jamais en
  « arabizi » ; dans une phrase mélangée, chaque partie dans sa langue) et un schéma JSON : `transcription` et `langue`
  (`fr`, `en`, `ar`, `other`, ou `none` si rien n'est audible). Mêmes clés, mêmes modèles et mêmes essais que pour
  l'assistant.
- Gestion des erreurs :

| Situation | Comportement |
|---|---|
| Trop de demandes par minute (429) | Attente courte (8 s au plus) puis nouvel essai ; sinon clé ou modèle suivant. |
| Quota du jour épuisé (429) | Clé suivante, puis modèle de secours ; la paire modèle + clé n'est plus essayée avant l'heure de reprise. |
| Service saturé ou indisponible (500, 503) | Modèle de secours tout de suite ; sur le dernier modèle, 3 essais avec une attente croissante. |
| Réseau (connexion impossible) | 3 essais avec une attente croissante, puis modèle de secours. |
| Délai dépassé, modèle introuvable (404) | Modèle de secours. |
| Réponse coupée ou JSON illisible | Un nouvel essai, puis modèle de secours. |
| Réflexion non prise en charge par le modèle | Même demande, sans le réglage de réflexion. |
| Clé refusée | Clé suivante ; si toutes sont refusées, message pour l'administrateur. |
| Message bloqué par les filtres, région non prise en charge | Message expliqué, sans nouvel essai. |

Rien n'est enregistré quand Gemini ne répond pas : le message reste dans la page, prêt à être renvoyé.

---

## 3. Données médicales, sécurité et confidentialité

| Règle | Mise en œuvre |
|---|---|
| Clé protégée | Appels à Gemini depuis le serveur seulement ; la clé n'est jamais envoyée au navigateur. |
| Accord explicite | Aucun message ni aucun enregistrement de voix ne part vers Google avant l'accord de l'utilisateur (table `etsi_ia_accord`, versionnée : version 2 depuis la dictée). Retrait possible à tout moment. |
| Voix envoyée à un service externe | Annoncé au point 4 de l'accord, puis rappelé sous le micro pendant chaque enregistrement : la voix part chez Google Gemini pour être transcrite, LabTrack ne la garde pas. |
| Voix jamais conservée | Ni fichier, ni ligne en base : l'enregistrement n'existe que le temps de la demande (dans le navigateur, puis dans la demande envoyée à Gemini). Seul le texte reconnu revient, dans la zone de saisie. |
| Micro | Demandé par le navigateur seulement au clic sur le micro, réservé au site (en-tête commun `Permissions-Policy: microphone=(self)` dans `index.php`), coupé dès la fin de l'enregistrement, à l'annulation ou quand on quitte la page. Les navigateurs n'ouvrent le micro que sur une page sûre : HTTPS, ou `localhost` / `127.0.0.1`. |
| Taille de l'audio | 60 secondes et 2,2 Mo au plus, vérifiés par le serveur dans l'en-tête du WAV (format PCM, fréquence, durée réelle) ; corps de la demande lu jusqu'à 3,2 Mo seulement. Un fichier vide, trop court, trop long ou qui n'est pas un WAV est refusé avant tout appel à Gemini. |
| Aucune identité envoyée | Ni nom, ni e-mail, ni identifiant de compte dans les demandes à Gemini (vérifié par les tests). Les consignes interdisent à l'assistant de demander une information d'identité. Pour le programme, seules les réponses au formulaire sont envoyées. |
| Mon compte seulement | Chaque requête filtre sur le compte connecté : une conversation ou un programme d'un autre compte est introuvable (404 ou retour à sa propre page). |
| Journal sans contenu | `etsi_ia_appel` garde le statut, le modèle, la durée et le nombre de jetons de chaque appel (type `assistant`, `programme` ou `voix`), jamais le texte des messages ni la voix. |
| Limites par compte | Par minute et sur 24 heures pour l'assistant ; 8 dictées par minute et 100 sur 24 heures, comptées à part des messages ; 5 programmes Gemini par jour. Les limites de la dictée sont des constantes de `ConversationService` (`VOICE_*`). |
| Protection des formulaires | API en POST avec le jeton CSRF dans l'en-tête `X-CSRF-Token` ; formulaires avec jeton CSRF ; connexion obligatoire ; backoffice réservé au rôle administrateur. |
| Affichage sûr | Les textes reçus sont insérés comme du texte (jamais `innerHTML`) ; aucun JavaScript dans les pages (politique CSP du projet). |
| Suppression du compte | Toutes les tables du module sont liées à `utilisateur` avec `ON DELETE CASCADE`. |

---

## 4. Architecture

```
Navigateur : assets/front/js/etsi-lang-gate.js .. écran et menu de langue
                                                    --> POST index.php?page=set_lang (commun), retour sur etsi&id=
             assets/front/js/etsi-assistant.js .. conversation
             assets/front/js/etsi-voice.js ...... dictée : micro, durée, silence, conversion en WAV 16 kHz
      |  POST index.php?page=etsi_api (JSON, jeton CSRF dans l'en-tête X-CSRF-Token)
      v
AssistantController ............ connexion, CSRF, lecture de la demande, réponse JSON, erreurs traduites
      v
ConversationService ............ validation, accord, limites par compte, historique et mémoire,
      |                          enregistrement (transaction), journal des appels, contrôle du WAV dicté
      +--> AssistantPrompt ..... consignes (réponse et transcription), langue de la réponse, schémas JSON,
      |                          mise en forme des réponses reçues
      +--> GeminiClient ........ appel HTTP (texte et audio), essais, clés, modèles de secours, lecture des erreurs
             +--> GeminiConfig . réglages : environnement, config/etsi.env, config/ai.local.php

ProgrammeController (formulaire, pages, suivi) --> ProgrammeGenerator
      +--> CoachCalculator (estimations) --> GeminiClient (rédaction) ou CoachRuleGenerator (règles)
      +--> MedicalContext (lecture seule du dossier médical, pour pré-remplir le formulaire)

CoachAdminController (backoffice) --> ConversationService::stats, ProgrammeModel::stats, catalogue
```

Langues : quatre notions restent séparées dans le code. La **langue de l'interface** est celle du site
(`$_SESSION['langue']`, changée par `set_lang`). La **langue des réponses** est imposée à Gemini par
`AssistantPrompt::system($lang, …, $replyLang)` ; aujourd'hui, toutes deux sont la langue choisie sur l'écran ou dans
le menu. La **langue parlée** est reconnue par Gemini à chaque dictée (champ `langue`) ; elle ne change ni l'interface
ni la langue des réponses, et sert seulement à prévenir si elle n'est ni le français, ni l'anglais, ni l'arabe. La
**transcription** est le texte tel qu'il a été dit, jamais traduit.

Le module garde l'organisation du projet : PHP sans framework, MVC avec `index.php?page=`, PDO avec requêtes
préparées, gabarits Novena (frontoffice) et backoffice de l'équipe, textes dans les 3 langues.

---

## 5. Fichiers du module

| Dossier ou fichier | Contenu |
|---|---|
| `config/etsi_autoload.php` | Définit `LABTRACK_PATH` et charge automatiquement les classes du module (appelé par `index.php`, `database/migrate.php` et les tests). |
| `config/etsi.env.example` | Modèle de configuration de Gemini, sans clé (copie à faire : `config/etsi.env`, jamais publiée ni servie par Apache). |
| `controllers/` | `AssistantController` (page et API de l'assistant), `ProgrammeController` (formulaire, programme, suivi), `CoachAdminController` (backoffice), `WhatIfController` (affichage des pages du module) ; services : `GeminiConfig`, `GeminiClient`, `GeminiException`, `AssistantPrompt`, `AssistantException`, `ConversationService`, `ProgrammeGenerator`, `MedicalContext`, `WhatIfClock` (date et heure de la Tunisie), `WhatIfMigrator` et `WhatIfSchema` (migrations). |
| `models/` | Entités (`ConversationModel`, `MessageModel`, `ProgrammeModel`, `SuiviModel`, `CategorieModel`, `AlimentModel`), ingrédients et photos d'un repas (`RepasIngredients`), calculs (`CoachCalculator`) et programme des règles (`CoachRuleGenerator`). |
| `views/front/etsi/` | `etsi_assistant.php` (assistant), `etsi_programme_form.php`, `etsi_programme_page.php`, `etsi_programme.php`, `etsi_repas.php` (« Voir détails » d'un repas), `etsi_suivi.php`, `etsi_programme_print.php`, `module_nav.php` (onglets « Assistant What-If » / « Mon programme »). |
| `views/back/pages/` | `etsi_admin.php` (tableau de bord et catalogue), `etsi_categorie_form.php`, `etsi_aliment_form.php`. |
| `assets/` | `front/css/what-if.css`, `back/css/what-if-admin.css`, `front/js/etsi-hero.js` (ouverture : titre écrit comme au clavier, introduction en ombre), `front/js/etsi-lang-gate.js` (écran et menu de langue), `front/js/etsi-assistant.js`, `front/js/etsi-voice.js` (dictée), `front/js/etsi-programme-form.js`, `front/js/etsi-programme.js`, `front/js/etsi-repas.js` (préparation animée d'un repas), `front/js/etsi-parties.js`, `front/images/aliments/` (photos des aliments). |
| `config/` | Routes dans `routes.php` (bloc « Module 5 »), `coach_questions.php` (questions du formulaire), `coach_exercices.php`, textes dans `lang/etsi/` (fr, en, ar). |
| `database/` | `migrations/` (changements de structure numérotés), `seeds/catalogue_depart.php` (catalogue d'aliments de départ), `migrate.php` (migrations en ligne de commande) ; fermé à Apache. |
| `tests/etsi/` | Tests automatiques et serveur Gemini simulé (fermé à Apache). |

---

### Photos des aliments

60 photos libres de droits (Wikimedia Commons et Flickr), recadrées en carré et réduites en WebP (320 x 320, moins de 1 Mo en tout), servies
par le site. Les noms qui désignent chaque aliment, l'auteur, la licence et la source sont dans `config/etsi_photos.php`
et dans le tableau ci-dessous. Un aliment sans photo garde son nom et une icône. L'assiette finale est
composée avec les photos des ingrédients du repas : aucune photo d'un autre plat n'est utilisée.

Ajouter une photo : déposer `assets/front/images/aliments/<nom>.webp`, puis sa fiche dans `config/etsi_photos.php`.

| Photo | Auteur | Licence | Source |
|---|---|---|---|
| tomate | Softeis | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Tomato_je.jpg> |
| poivron | Kham Tran - www.khamtran.com | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Green-Yellow-Red-Pepper-2009.jpg> |
| courgette | Evan-Amos | Domaine public | <https://commons.wikimedia.org/wiki/File:CSA-Striped-Zucchini.jpg> |
| carotte | Ovva olfa | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:(%D8%AE%D8%B6%D8%A7%D8%B1_(%D8%B3%D9%81%D9%86%D8%A7%D8%B1%D9%8A%D8%A9_%2B%D9%84%D9%81%D8%AA).JPG> |
| epinards | Nillerdk | CC BY 3.0 | <https://commons.wikimedia.org/wiki/File:Spinach_leaves.jpg> |
| salade-mechouia | Ovva olfa | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:%D8%B3%D9%84%D8%B7%D8%A9_%D9%85%D8%B4%D9%88%D9%8A%D8%A9.JPG> |
| orange | Ivar Leidus | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Oranges_-_whole-halved-segment.jpg> |
| pomme | Abhijit Tembhekar from Mumbai, India | CC BY 2.0 | <https://commons.wikimedia.org/w/index.php?curid=7823406> |
| dattes | M. Dhifallah | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Dattes_deglet_from_Biskra.jpg> |
| figue | Living in Monrovia | CC BY-SA 2.0 | <https://www.flickr.com/photos/69166981@N00/3812455440> |
| pasteque | Kwameghana | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Divided_Water_Melon.jpg> |
| banane | robin_24 | CC BY 2.0 | <https://www.flickr.com/photos/53507547@N06/5129712590> |
| couscous | Viriditas | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Cavities_in_couscous_after_boiling_then_rapidly_cooling.jpeg> |
| pain-complet | How can I recycle this | CC BY 2.0 | <https://www.flickr.com/photos/87481332@N00/157108084> |
| flocons-avoine | en:user:Hankwang | Domaine public | <https://commons.wikimedia.org/wiki/File:Rolled_oats.jpg> |
| riz-complet | jules:stonesoup | CC BY 2.0 | <https://www.flickr.com/photos/58367355@N00/4302326650> |
| pates-completes | raincrystal | CC BY-SA 2.0 | <https://www.flickr.com/photos/79491776@N00/2109174355> |
| pomme-de-terre | Lablascovegmenu | CC BY 2.0 | <https://www.flickr.com/photos/35022955@N06/7900483050> |
| pois-chiches | ella.o | CC BY 2.0 | <https://www.flickr.com/photos/155807330@N05/45508607031> |
| lentilles | User:Justinc | CC BY-SA 2.0 | <https://commons.wikimedia.org/wiki/File:3_types_of_lentil.jpg> |
| feves | Habib M'henni | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Foul_Mdammis,_Tunisie.jpg> |
| haricots-blancs | Rasbak | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Phaseolus_vulgaris_white_beans,_witte_boon.jpg> |
| oeufs | Amin | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Soft-boiled-egg.jpg> |
| sardines | Monica_Loirinha | CC BY-SA 2.0 | <https://commons.wikimedia.org/wiki/File:Grilled_Sardines_(28672345768).jpg> |
| thon | Nacho from Oviedo, España | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Bonito_del_Norte_en_aceite_de_oliva.jpg> |
| daurade | cyclonebill from Copenhagen, Denmark | CC BY-SA 2.0 | <https://commons.wikimedia.org/wiki/File:Dorade_(4834775900).jpg> |
| poulet | Sharon Chen from Austin, United States | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Grilled_Chicken_Breasts_(28905381261).jpg> |
| agneau | Roger469 | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Agnello_arrosto.03.con_patate,verdure_e_aromi_cotto.jpg> |
| lait | NIAID | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Glass_of_Milk_(33657535532).jpg> |
| yaourt | Rainer Zenz | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Joghurt.jpg> |
| leben | Ukko-wc | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Buttermilk-(right)-and-Milk-(left).jpg> |
| ricotta | fugzu | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Ricotta_dome_on_plate_from_the_top.jpg> |
| huile-olive | Dina Said | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Egyptian_Olives.jpg> |
| amandes | Ivar Leidus | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Almonds_-_in_shell,_shell_cracked_open,_shelled,_blanched.jpg> |
| noix | Ivar Leidus | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Walnuts_-_whole_and_open_with_halved_kernel.jpg> |
| arachides | Vis M | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Roasted_peanuts.jpg> |
| eau | Jnanaranjan sahu | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:A_Glass_Full_of_Water.jpg> |
| the-vert | MrsMyer at German Wikipedia | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:BoneChinaTassemitgr%C3%BCnemTee.JPG> |
| jus-orange | rawpixel.com | CC0 | <https://commons.wikimedia.org/wiki/File:Orangejuice.jpg> |
| oignon | Colin | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Mixed_onions.jpg> |
| ail | Dubravko Sorić SoraZG on Flickr | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Opened_garlic_bulb_with_garlic_clove.jpg> |
| citron | Elena Chochkova | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:P1030323.JPG> |
| concombre | Stephen Ausmus, USDA ARS | Domaine public | <https://commons.wikimedia.org/wiki/File:ARS_cucumber.jpg> |
| laitue | Hwaja Götz | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:60_Jahre_DNA_38.jpg> |
| aubergine | Joydeep | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Solanum_melongena_24_08_2012_(1).JPG> |
| brocoli | cyclonebill from Copenhagen, Denmark | CC BY-SA 2.0 | <https://commons.wikimedia.org/wiki/File:Broccoli_(4690879117).jpg> |
| haricots-verts | Simon Speed | CC0 | <https://commons.wikimedia.org/wiki/File:FrenchBeans.JPG> |
| petits-pois | David Adam Kess | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:(Pisum_sativum),_A_pea_is_a_most_commonly_green.JPG> |
| champignons | chris_73 | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:ChampignonMushroom.jpg> |
| potiron | Infrogmation of New Orleans | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:FrenchMarketPumpkinsB.jpg> |
| avocat | B.navez | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Persea_americana_fruit_2.JPG> |
| fraises | Ivar Leidus | CC BY-SA 4.0 | <https://commons.wikimedia.org/wiki/File:Garden_strawberry_(Fragaria_%C3%97_ananassa)_single2.jpg> |
| raisin | Vyacheslav Argenberg | CC BY 4.0 | <https://commons.wikimedia.org/wiki/File:Grapes,_Rostov-on-Don,_Russia.jpg> |
| grenade | Augustus Binu : flickr | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Pomegranate_Juice_(2019).jpg> |
| fromage | Tim Reckmann | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:International_cheese_platters.jpg> |
| boeuf | Michael C. Berch, aka MCB at en.wikipedia | CC BY-SA 2.5 | <https://commons.wikimedia.org/wiki/File:Standing-rib-roast.jpg> |
| dinde | Patrick Fitzgerald from Atlanta, GA, USA | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Thanksgiving_Turkey.jpg> |
| crevettes | rovingI | CC BY 2.0 | <https://commons.wikimedia.org/wiki/File:Spicy_fried_King_Prawns.jpg> |
| olives | en:User:Nickfraser | CC BY-SA 3.0 | <https://commons.wikimedia.org/wiki/File:Olivesfromjordan.jpg> |
| miel | Scott Bauer, USDA ARS | Domaine public | <https://commons.wikimedia.org/wiki/File:Runny_hunny.jpg> |

## 6. Fichiers communs modifiés

| Fichier | Modification | Pourquoi |
|---|---|---|
| `index.php` | 1 ligne : `require_once __DIR__ . '/config/etsi_autoload.php';` | Charger les classes du module depuis le point d'entrée unique. |
| `config/routes.php` | Bloc « Module 5 « Et si… » » : les 14 routes du module | Même table de routes que les autres modules. |
| `controllers/AuthController.php` | pages du module ajoutées aux pages de retour après un changement de langue. | changement de langue sur ses pages. |
| `views/front/includes/navbar.php` | Lien « Et si… » | Menu du frontoffice. |
| `views/front/user_space.php` | Lien de la carte « Et si… » | Accès depuis « Mon espace ». |
| `views/back/partials/sidebar.php` | Lien du module dans le backoffice | Menu de l'administrateur. |
| `assets/js/form-validation.js`, `views/helpers.php` | Règle « nombre entre un minimum et un maximum » et son message | Vérification des formulaires du programme dans le navigateur. |
| `README.md` (racine) | Ligne du module 5 dans le tableau des modules | Description à jour du module (sans les scénarios). |

---

## 7. Base de données

| Table | Contenu | Liens |
|---|---|---|
| `etsi_ia_conversation` | Conversations : titre, faits retenus, urgence signalée | `user_id` → `utilisateur`, CASCADE |
| `etsi_ia_message` | Messages (question ou réponse, suggestions et modèle de la réponse) | `conversation_id` → `etsi_ia_conversation`, CASCADE |
| `etsi_ia_appel` | Journal des appels à Gemini (type `assistant`, `programme` ou `voix` pour la dictée) : statut, modèle, durée, jetons ; jamais de texte ni d'audio | `user_id` → `utilisateur`, CASCADE |
| `etsi_ia_accord` | Accord de l'utilisateur et version du texte accepté (version 2 depuis la dictée) | `user_id` → `utilisateur`, CASCADE |
| `etsi_programme` | Programmes : réponses, estimations, contenu, modèle (Gemini ou règles), semaines faites | `user_id` → `utilisateur`, CASCADE |
| `etsi_suivi` | Suivi quotidien (une journée par jour et par programme) | `programme_id` → `etsi_programme`, CASCADE |
| `etsi_categorie` | Catégories du catalogue d'aliments | — |
| `etsi_aliment` | Aliments du catalogue (valeurs pour 100 g, portion, allergènes, actif) | `categorie_id` → `etsi_categorie`, RESTRICT (une catégorie qui contient des aliments n'est pas supprimée) |
| `etsi_migration` | Migrations déjà appliquées (nom du fichier et date d'application) | — |

**Migrations.** La structure des tables est décrite par les fichiers numérotés de `database/migrations/`, appliqués
une seule fois et dans l'ordre (`WhatIfMigrator`), puis notés dans `etsi_migration` :

| Fichier | Rôle |
|---|---|
| `001_tables_initiales.sql` | Création des tables du module. |
| `002_mise_a_niveau.php` | Mise au format actuel d'une base créée par une ancienne version du module (rôle des catégories, type `voix`). |
| `003_noms_des_tables.php` | Tables du programme renommées sans le préfixe `coach` (données conservées). |
| `004_catalogue_depart.php` | Catalogue d'aliments de départ (`database/seeds/catalogue_depart.php`), inséré seulement si le catalogue est vide. |

Il n'y a rien à exécuter dans phpMyAdmin : après le `database.sql` commun, les migrations en attente sont appliquées
au premier passage sur le module. Elles peuvent aussi être lancées (ou seulement vérifiées) à l'avance :

```powershell
C:\xampp\php\php.exe database\migrate.php --status
C:\xampp\php\php.exe database\migrate.php
```

Un changement de structure s'ajoute toujours dans un nouveau fichier (`005_….sql` ou `005_….php`), jamais en
modifiant une migration déjà publiée.

---

## 8. Routes

| Route (`index.php?page=`) | Méthode | Rôle |
|---|---|---|
| `etsi` | GET | Page de l'assistant : écran de choix de la langue, puis conversation (`?id=` : conversation ouverte au chargement) |
| `etsi_api` | POST (JSON) | API de l'assistant : `state`, `open`, `send`, `delete`, `consent`, `withdraw`, `transcribe` (dictée : `audio`, WAV en base64 ; réponse `text` et `langue`) |
| `set_lang` (route commune) | POST | Choix de la langue sur l'écran ou dans le menu : `back=etsi`, `back_query=id=…`, retour sur la même conversation |
| `etsi_programme` | GET / POST | Programme et suivi du jour (`?id=`, `?tab=`) |
| `etsi_programme_form` | GET / POST | Formulaire, puis préparation du programme (`?from=` : réponses reprises d'un programme précédent) |
| `etsi_programme_print` | GET | Version imprimable (`?id=`) |
| `etsi_programme_week` | POST | Cocher ou décocher une semaine (refusé pour un programme terminé) |
| `etsi_programme_delete` | POST | Supprimer un programme et son suivi |
| `etsi_suivi_delete` | POST | Supprimer la journée de suivi d'aujourd'hui |
| `admin_etsi` | GET | Backoffice : état de Gemini, chiffres, catalogue (`?q=`, `?categorie=`, `?sort=`) |
| `admin_etsi_categorie`, `admin_etsi_aliment` | GET / POST | Ajouter ou modifier une catégorie, un aliment (`?id=`) |
| `admin_etsi_categorie_delete`, `admin_etsi_aliment_delete`, `admin_etsi_aliment_toggle` | POST | Supprimer, activer ou désactiver |

Toutes les actions POST vérifient le jeton CSRF et le propriétaire ; les pages `admin_etsi*` exigent le rôle administrateur.

---

## 9. Tests

Les tests se lancent en ligne de commande depuis le dossier du projet. **Aucun test n'appelle le vrai Gemini** :
ceux qui en ont besoin démarrent un serveur Gemini simulé (`tests/etsi/mock_gemini.php`, serveur intégré de PHP sur
`127.0.0.1`), qui reproduit les réponses et les erreurs de l'API (429, 400 clé invalide, 404, 503, demande bloquée,
réponse coupée…) et note chaque demande reçue (jamais la valeur de la clé).

```powershell
C:\xampp\php\php.exe tests\etsi\run_all.php http://localhost/Esprit-PW-2A13-2027-LabTrack/index.php
```

Sans l'adresse, seuls les tests sans Apache sont lancés.

| Test | Ce qui est vérifié | Besoin |
|---|---|---|
| `texts_test.php` | Textes des 3 langues : clés utilisées, mêmes clés et marqueurs, clés construites par le code, textes du JavaScript (`etsi-assistant.js`, `etsi-voice.js`) | — |
| `clock_test.php` | Date et heure de la Tunisie quel que soit le fuseau de PHP, cas autour de minuit et en été | — |
| `migration_test.php` | Migrations dans des bases temporaires : découpage SQL, ordre, reprise après échec, base neuve, mise à niveau d'une ancienne base, deuxième passage sans effet | MySQL |
| `gemini_client_test.php` | Réglages, forme de la demande, chaque cas d'erreur de l'API (limites, quota retenu jusqu'à la reprise, clés, modèle saturé et modèles de secours, réflexion, blocage, réponse illisible, région, délai) | — |
| `assistant_service_test.php` | Accord, validation, mémoire et historique envoyés, aucune identité, séparation entre comptes, erreurs sans enregistrement, limites par compte, urgence, nettoyage et mise en forme des réponses, réponse dans la langue choisie (même pour un message dans une autre langue, et après un changement de langue en cours de conversation), dictée (lecture de l'en-tête WAV, refus avant Gemini, audio envoyé, consignes de transcription, texte et langue reçus, silence, limites de la dictée séparées de celles des messages), suppression, statistiques | MySQL |
| `programme_generator_test.php` | Programme des règles, programme de Gemini vérifié, seconde chance, repli sur les règles, limite du jour, aliments à éviter | MySQL |
| `repas_ingredients_test.php` | Photos (fichier, auteur, licence), ingrédients de tous les repas des règles dans les 3 langues, textes libres, aliments sans photo | – |
| `assistant_http_test.php` | Fichiers protégés, connexion, CSRF, écran et menu de langue, retour sur la conversation après un changement de langue (arabe de droite à gauche), dictée refusée (sans jeton, vide, mal encodée, pas un WAV, plus de 60 s), envoi de la voix annoncé, API complète par Apache, séparation entre comptes, erreurs traduites, journaux sans erreur | Apache, MySQL |
| `programme_http_test.php` | Formulaire, programme, suivi, accès entre comptes, préparation par Gemini et repli, backoffice | Apache, MySQL |

- Les tests qui écrivent dans la base créent des comptes `…@example.test` et les suppriment avec toutes leurs données.
- Les tests HTTP avec le serveur simulé créent un `config/etsi.env` temporaire **seulement s'il n'existe pas**, et le
  suppriment à la fin. Si vous avez déjà un `config/etsi.env`, ces parties sont sautées pour ne pas toucher à vos réglages.
- Le serveur simulé ne reconnaît aucune parole : pour une dictée, il indique seulement la durée du WAV reçu. La
  reconnaissance d'une vraie voix a donc été essayée à part, avec la vraie clé.

### Points encore à vérifier à la main

| Point | Pourquoi | Comment |
|---|---|---|
| Dictée avec un vrai micro et de vraies voix (dialecte tunisien, accents, bruit) | Essais faits avec des voix de synthèse et un micro simulé | Faire dicter des phrases (dont des phrases mélangées tunisien et français) par plusieurs personnes et relire les textes |
| Firefox, Safari et vrais téléphones | Contrôles faits avec Chrome et une émulation de téléphone | Ouvrir l'assistant, dicter et remplir le programme sur ces navigateurs |
| Cas du micro provoqués dans le navigateur (absent, déjà utilisé, hors connexion, arrêt à 60 s, touche Échap) | Messages vérifiés dans les 3 langues, limite de 60 s vérifiée côté serveur | Provoquer chaque cas une fois |
| Tous les modèles Gemini épuisés en même temps | Vérifié avec le serveur simulé seulement | Observer le message affiché si cela arrive |
| Impression réelle du programme | Version imprimable vérifiée par HTTP | Imprimer ou enregistrer en PDF depuis le navigateur |

---

## 10. Dépannage

| Code affiché | Cause probable | Que faire |
|---|---|---|
| `not_configured` | Aucune clé trouvée | Suivre l'[étape 2](#étape-2--donner-la-clé-au-module). |
| `invalid_key` | Clé invalide, expirée, ou API Gemini non activée pour ce projet Google | Recréer une clé sur AI Studio et la remplacer. |
| `quota` | Quota gratuit du jour épuisé | Attendre le lendemain, ou ajouter une deuxième clé (`cle1,cle2`). |
| `rate_limited` | Trop de demandes en une minute chez Google | Réessayer après le délai indiqué. |
| `user_rate`, `user_daily` | Limite par compte du module atteinte | Attendre, ou ajuster `WHATIF_MAX_PER_MINUTE` / `WHATIF_MAX_PER_DAY`. |
| `voice_rate`, `voice_daily` | Limite de dictée atteinte (8 par minute, 100 sur 24 heures) | Attendre le délai indiqué, ou écrire le message au clavier. |
| `audio_empty` | Rien d'audible : enregistrement trop court, micro coupé ou silence | Vérifier le micro choisi par le navigateur, parler plus près du micro. |
| `audio_too_long` | Enregistrement de plus de 60 secondes | Dicter en plusieurs fois. |
| `audio_format` | Enregistrement illisible, format non pris en charge par le navigateur | Essayer un navigateur récent (Chrome, Edge, Firefox, Safari). |
| Micro refusé ou non pris en charge (message sous la zone de saisie) | Autorisation refusée dans le navigateur, aucun micro branché, micro pris par une autre application, ou page ouverte en HTTP sur une autre adresse que `localhost` | Autoriser le micro dans les réglages du site (icône à gauche de l'adresse), fermer l'autre application, servir le site en HTTPS. |
| `model_not_found` | Nom de modèle inconnu ou retiré par Google | Mettre un modèle Flash disponible dans AI Studio dans `GEMINI_MODEL`. |
| `region` | Offre gratuite non disponible depuis la région du serveur | Utiliser une clé et un serveur dans une région prise en charge. |
| `timeout` | Réponse trop lente | Réessayer ; augmenter `GEMINI_TIMEOUT` ; choisir `GEMINI_THINKING_LEVEL=minimal`. |
| `network` | Le serveur ne joint pas Google (connexion, pare-feu, certificats) | Vérifier la connexion Internet ; dans `C:\xampp\php\php.ini`, `curl.cainfo` doit désigner un fichier de certificats (XAMPP fournit `C:\xampp\apache\bin\curl-ca-bundle.crt`), puis redémarrer Apache. |
| `blocked` | Message refusé par les filtres de sécurité de Gemini | Reformuler la question. |
| `bad_response` | Réponse incomplète | Réessayer. |
