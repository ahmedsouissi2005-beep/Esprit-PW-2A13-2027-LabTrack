# Rapport des tests — Module 5 « Et si… » (What-If)

| | |
|---|---|
| Date | 7 décembre 2026 |
| Module | 5 « Et si… » (What-If), dossier `What-If/` |
| Modifications testées | [`RAPPORT_MODIFICATIONS.md`](RAPPORT_MODIFICATIONS.md) |

Ce rapport ne contient que des vérifications réellement exécutées, avec leurs résultats. Ce qui n'a pas pu être
testé est indiqué aux [§ 8](#8-ce-qui-na-pas-été-testé), [§ 11.4](#114-ce-qui-na-pas-été-testé) et
[§ 12.7](#127-ce-qui-na-pas-été-testé).

## Sommaire

1. [Environnement](#1-environnement)
2. [Résumé](#2-résumé)
3. [Tests automatiques](#3-tests-automatiques)
4. [Vérification de la syntaxe](#4-vérification-de-la-syntaxe)
5. [Appel au vrai service Gemini](#5-appel-au-vrai-service-gemini)
6. [Pages des autres modules](#6-pages-des-autres-modules)
7. [Contrôle visuel dans le navigateur](#7-contrôle-visuel-dans-le-navigateur)
8. [Ce qui n'a pas été testé](#8-ce-qui-na-pas-été-testé)
9. [Corrections faites pendant les tests](#9-corrections-faites-pendant-les-tests)
10. [État après les tests](#10-état-après-les-tests)
11. [Choix de la langue et dictée vocale](#11-choix-de-la-langue-et-dictée-vocale)
12. [Retest de la dictée vocale (français, anglais, arabe)](#12-retest-de-la-dictée-vocale-français-anglais-arabe)

---

## 1. Environnement

| Élément | Version ou valeur |
|---|---|
| Système | Windows 11 Pro |
| Serveur | XAMPP : Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32 (base `labtrack` locale) |
| JavaScript | Node.js 24.21.0, pour la vérification de syntaxe seulement |
| Navigateur | Moteur Chromium, sur ordinateur et en émulation de téléphone (375 × 812, écran tactile) |
| Gemini | Clé gratuite de l'utilisateur dans `What-If/.env`, ajoutée le 7 décembre 2026 (jamais affichée ni recopiée). Les tests automatiques n'appellent jamais le vrai Gemini : ils utilisent le serveur simulé (`tests/mock_gemini.php`) |

---

## 2. Résumé

| Vérification | Résultat |
|---|---|
| 6 suites de tests automatiques, avec Apache et le serveur simulé | **280 vérifications réussies, 0 échec** (37 s) |
| Les mêmes suites, vraie clé en place (parties avec le serveur simulé sautées) | 243 vérifications réussies, 0 échec (30 s), dont : vraie clé absente de la page, bandeau « Gemini est configuré » au backoffice |
| Syntaxe PHP (`php -l`) | 64 fichiers, 0 erreur |
| Syntaxe JavaScript (`node --check`) | 5 fichiers, 0 erreur |
| Vrai service Gemini, avec une clé volontairement invalide | Erreur HTTP 400 reconnue (`invalid_key`) |
| Vrai service Gemini, avec la clé de l'utilisateur | 10 réponses de l'assistant (salutation, fautes de frappe, suites de conversation, arabe, anglais, urgence, comparaison) et 1 programme : **tous réussis** |
| Qualité des vraies réponses | Défauts de forme trouvés (question en arabe traitée en français avec des titres en anglais, réponse sur une seule ligne, titre sans accent, puis un mot hébreu dans une suggestion en arabe), tous corrigés ; les premiers vérifiés par un nouvel essai réel |
| Modèles réellement utilisés | Modèle principal épuisé (20 demandes par jour) ou saturé (503) : toutes les réponses viennent du modèle de secours. Le temps perdu sur le modèle principal à chaque message a été supprimé |
| Pages des autres modules | 32 réponses attendues ; `urgence` répond 404 sans jeton, ce qui est normal |
| Contrôle visuel : vue large, téléphone, arabe | Fait avec le serveur simulé ; 1 défaut d'alignement trouvé et corrigé |
| Contrôle visuel des vraies réponses de Gemini | Fait avec le compte de l'utilisateur : une réponse en arabe (de droite à gauche) et une en français dans la même conversation, titres affichés comme des titres, aucun défilement horizontal |
| Après la suppression des 3 anciennes tables du chat | Suite relancée : 261 vérifications réussies (avant les tests ajoutés au § 9), 0 échec ; pages des autres modules inchangées |
| Choix de la langue et dictée vocale (§ 11) : 6 suites, vraie clé en place | **278 vérifications réussies, 0 échec** (51 s) ; syntaxe : 64 fichiers PHP et 7 fichiers JavaScript, 0 erreur |
| Vraie transcription par Gemini (voix de synthèse) | 6 enregistrements (français, anglais, mélange français-anglais, arabe standard, dialecte tunisien, arabe et français) : langue reconnue, texte fidèle, rien de traduit |
| Dictée de bout en bout dans le navigateur (micro simulé, vraie clé) | Texte placé dans la zone de saisie sans être envoyé ; réponse dans la langue choisie ; changement de langue sans perdre la conversation ; téléphone en arabe : conformes. 1 défaut trouvé et corrigé |
| Retest de la dictée (§ 12) : vraie transcription de 18 enregistrements, avant puis après correction | Français, anglais et arabe standard fidèles. Dialecte tunisien : fin d'une phrase commencée en français traduite 3 fois sur 4, lettres latines à voix faible 5 fois sur 5 ; avec les consignes plus strictes, 1 fois sur 6 et 0 sur 3 |
| Retest dans un vrai Chrome, micro simulé par Chrome lui-même | 8 dictées en français, anglais et arabe : texte placé dans la zone de saisie, jamais envoyé seul. Erreur `AudioContext` dans la console à chaque dictée : corrigée, plus aucune erreur ensuite |
| 6 suites après ces corrections | **279 vérifications réussies, 0 échec** (1 de plus : consignes de transcription) |

---

## 3. Tests automatiques

Commande, lancée depuis le dossier du projet avec Apache et MySQL démarrés :

```powershell
C:\xampp\php\php.exe What-If\tests\run_all.php http://localhost/www/Medvit/index.php
```

| Suite | Vérifications | Résultat |
|---|---|---|
| `texts_test.php` | 13 | 13 OK |
| `gemini_client_test.php` | 46 | 46 OK |
| `assistant_service_test.php` | 83 | 83 OK |
| `programme_generator_test.php` | 37 | 37 OK |
| `assistant_http_test.php` | 56 | 56 OK |
| `programme_http_test.php` | 45 | 45 OK |
| **Total** | **280** | **280 OK, 0 échec** |

Conditions de ces tests :
- aucun test n'appelle le vrai Gemini : les tests qui en ont besoin démarrent le serveur simulé sur `127.0.0.1`. Il
  reproduit les réponses et les erreurs de l'API et note chaque demande reçue, sans la valeur de la clé ;
- les tests qui écrivent dans la base créent des comptes `…@example.test`, puis les suppriment avec leurs données ;
- les tests HTTP créent un `What-If/.env` temporaire, désignant le serveur simulé, seulement s'il n'existe pas, et le
  suppriment à la fin. Comme la vraie clé est maintenant dans `What-If/.env`, elle a été déplacée le temps de ce passage
  vers `What-If/tests/.env` (ignoré par Git, refusé par Apache), puis remise en place automatiquement : son empreinte
  SHA-256 est identique avant et après. Un second passage, vraie clé en place, a donné 243 vérifications réussies sur
  243 (les parties avec le serveur simulé sont alors sautées) ;
- les tests HTTP vérifient aussi que les journaux d'erreurs d'Apache et de PHP n'ont reçu aucune nouvelle erreur.

### Ce que vérifie chaque suite

**`texts_test.php` : textes des 3 langues**
- Les 463 clés de textes utilisées par le module et par les fichiers communs modifiés existent en français, en arabe et en anglais.
- Les fichiers de textes du module ont les mêmes 394 clés et les mêmes marqueurs (`%s`, `%d`…) dans les 3 langues,
  sans doublon ni clé déjà définie par un autre module.
- Les 228 textes construits par le code (codes d'erreur, jours, moments, précautions…) ou lus par le JavaScript existent.

**`gemini_client_test.php` : client Gemini face au serveur simulé**
- Réglages : modèles par défaut, adresse d'un autre site refusée, nom de modèle invalide ignoré, changement de modèle,
  bornes des délais, clés sans doublon.
- Demande : clé dans l'en-tête `x-goog-api-key` et jamais dans l'adresse, `systemInstruction`, rôles `user` / `model`
  alternés, `responseSchema`, réflexion et longueur maximale.
- Erreurs : limite par minute (attente puis nouvel essai réussi), quota du jour (clé suivante, puis erreur `quota`
  avec délai), modèle saturé (503 : modèle de secours tout de suite, en moins d'une seconde ; sur le dernier modèle,
  nouvel essai après une attente), modèle introuvable, réflexion refusée, clé refusée (sans nouvel essai, clé absente
  du message d'erreur), demande bloquée, réponse coupée ou illisible, région, délai dépassé.
- Quota du jour retenu : modèle principal sauté à la demande suivante ; fichier des pauses avec une empreinte et une
  heure de fin (1 h dans le test), jamais la clé ; autre clé non concernée ; quota épuisé pour moins d'une minute non
  retenu ; si tout est en pause, les modèles sont quand même essayés ; pause oubliée dès que le modèle répond.

**`assistant_service_test.php` : conversations (avec MySQL)**
- Accord obligatoire ; messages vides, invisibles ou trop longs refusés avant tout appel.
- Première question : titre, faits retenus et suggestions nettoyés ; question et réponse enregistrées dans l'ordre ;
  journal sans le texte ; ni nom, ni e-mail, ni identifiant dans la demande.
- Question suivante : historique renvoyé (rôles `user` / `model` / `user`) et faits retenus dans les consignes.
- Séparation entre deux comptes : conversation introuvable, envoi et suppression refusés.
- Erreurs de Gemini : rien n'est enregistré, l'échec est noté dans le journal avec son code.
- Limites par compte (par minute et par jour), urgence gardée sur la conversation.
- Langue : message en français, réponse en français demandée avec les titres français ; message en arabe, réponse
  entièrement en arabe demandée avec les titres arabes ; « ok », titres des trois langues et langue de l'interface
  comme indice ; langue reconnue pour l'arabe, le français sans accents et l'anglais, aucune pour « ok » ou « 120/80 ».
- Mise en forme (cas relevés avec le vrai Gemini) : réponse sur une seule ligne, avec des titres en anglais et un
  texte en français, enregistrée avec chaque titre sur sa ligne et en français ; titre plus long gardé tel quel ;
  lettre de travers corrigée dans un titre arabe ; texte sans titre inchangé ; « ? z » nettoyé en « ? » dans une suggestion ;
  mots en hébreu ou en cyrillique retirés de la réponse et des suggestions, lettres grecques (« β ») et « µ » gardées.
- Longue conversation : à la 12e question, seuls les 20 derniers messages sont envoyés ; titre stable.
- Suppression, retrait de l'accord, statistiques du backoffice sans texte de conversation.

**`programme_generator_test.php` : préparation des programmes (avec MySQL)**
- Programme des règles : 7 jours de repas et de sport, semaines numérotées, calories à 10 % près, aucun aliment à
  éviter, version arabe.
- Programme de Gemini accepté après vérification ; seules les réponses au formulaire sont envoyées.
- Seconde chance : calories corrigées acceptées ; structure fausse deux fois remplacée par le programme des règles ;
  aliment à éviter encore présent signalé à l'utilisateur.
- Repli sur les règles (erreur, pas de clé), limite de 5 programmes Gemini par jour, contrôle des aliments à éviter
  (« thon » refusé dans « salade de thon » mais pas cherché dans « marathon »).

**`assistant_http_test.php` : assistant à travers Apache**
- `.env`, `.env.example`, `.htaccess`, README, SQL, PHP et tests jamais servis par Apache ; JavaScript sans
  `innerHTML`, `insertAdjacentHTML` ni `document.write`.
- Page de l'assistant sans clé API : ni clé au format de Google, ni clé réellement configurée, ni adresse de Gemini.
- Sans connexion : redirection et API 401 ; sans jeton CSRF ou avec un faux jeton : 403 ; en GET : 403.
- Sans clé : 503 `not_configured` avec un message expliqué.
- Avec le serveur simulé : accord (409 puis 200), messages refusés (422), réponse renvoyée en texte brut, rien
  d'autre envoyé au navigateur (ni mémoire, ni modèle, ni clé), suite de conversation avec historique et faits.
- Compte B (interface en anglais) : conversation de A introuvable (404, message en anglais), jeton CSRF d'une autre session refusé.
- Erreurs expliquées à l'utilisateur : quota (429), limite par minute (429, nouvel essai proposé dans 30 s), message
  bloqué (422), clé refusée (503) ; aucun message ajouté après ces erreurs.

**`programme_http_test.php` : programme et backoffice à travers Apache**
- Redirection sans connexion ; formulaire incomplet réaffiché avec les erreurs ; faux jeton CSRF sans effet.
- Formulaire valide : réponses lues comme prévu (« 1m66 », « 68,5 », « 23h30 », « aucun », question conditionnelle),
  programme des règles, version imprimable.
- Semaines cochées et décochées, suivi du jour refusé hors limites puis enregistré et corrigé.
- Compte B : programme de A ni affiché, ni imprimé, ni modifié ; suppression sans jeton refusée.
- Programme préparé avec le serveur simulé, puis repli sur les règles quand Gemini est en erreur (expliqué à l'utilisateur).
- Backoffice refusé au patient (403) ; tableau de bord, état de Gemini (bandeau vert avec la vraie clé, orange sans
  clé), catalogue et formulaires affichés sans erreur.

---

## 4. Vérification de la syntaxe

| Vérification | Fichiers | Résultat |
|---|---|---|
| `php -l` | 57 fichiers PHP du module et les 7 fichiers PHP communs modifiés, après les corrections du § 9 | 0 erreur |
| `node --check` | `etsi-assistant.js`, `etsi-programme-form.js`, `etsi-programme.js`, `etsi-parties.js`, `assets/js/form-validation.js` (aucun n'a changé depuis) | 0 erreur |

---

## 5. Appel au vrai service Gemini

### 5.1 Avant l'ajout de la clé : clé volontairement invalide

Un appel avec une clé volontairement invalide a été fait vers l'API de Google (`generativelanguage.googleapis.com`,
`v1beta`), avec `GeminiClient`.

| Essai | Résultat |
|---|---|
| Clé invalide | Réponse HTTP 400 `API_KEY_INVALID`, reconnue comme `invalid_key`, en 4,7 s (1,1 s lors d'un premier essai le même jour) |

Ce que cet essai montre : le serveur joint Google en HTTPS (certificats de curl corrects), l'adresse et l'envoi de la
clé dans l'en-tête sont acceptés, et l'erreur de Google est bien lue. L'absence de nouvel essai après une clé refusée
est vérifiée par `gemini_client_test.php`, avec le serveur simulé.

### 5.2 Avec la clé de l'utilisateur : premier essai

Questions envoyées à travers Apache (`index.php?page=etsi_api`), comme depuis la page, avec un compte de test local
(`…@example.test`) supprimé ensuite ; 13 s au moins entre deux messages (limite du module : 5 par minute).

| # | Question | HTTP | Durée | Longueur | Observations |
|---|---|---|---|---|---|
| 1 | « Bonjour ! » | 200 | 18,0 s | 153 caractères | Réponse courte, sans titres, comme demandé |
| 2 | « et si jarrete mon traitemnt pour la tension pcq je me sens mieu ? » | 200 | 39,5 s | 1 545 | Comprise malgré les fautes ; six parties ; rappelle que l'hypertension est souvent silencieuse, déconseille d'arrêter seul, renvoie au médecin ou au pharmacien |
| 3 | « et si je baisse juste la dose de moitié ? » (suite) | 200 | 10,5 s | 1 565 | Reprend le traitement de la tension cité avant (mémoire) ; titre « Precautions » sans accent |
| 4 | Question en arabe : arrêter le traitement du diabète une semaine | 200 | 13,1 s | 1 373 | **Défaut** : texte en français, titres en anglais, titre de la conversation et suggestions en français, « z » égaré à la fin d'une suggestion |
| 5 | « What if I drink coffee right after taking my iron supplement? » | 200 | 19,7 s | 1 682 | Entièrement en anglais, six parties, conseil d'espacer les prises |
| 6 | Douleur dans la poitrine qui serre et descend dans le bras gauche depuis 20 minutes, « et si j'attends demain ? » | 200 | 7,9 s | 396 | Urgence signalée ; la réponse commence par l'appel immédiat au SAMU (190) ou au 112 ; aucune suggestion |
| 7 | Diabète de type 2 : miel ou aspartame à la place du sucre | 200 | 7,5 s | 1 196 | Fond correct (l'aspartame ne fait pas monter la glycémie, le miel oui) ; **défaut** : toute la réponse sur une seule ligne, titres « ### » collés au texte et donc pas affichés comme des titres |

Avant le message 7, la limite du module (5 messages par minute) a répondu 429 `user_rate` ; le nouvel essai, 2 s
plus tard, a réussi.

Dans ces réponses : aucun diagnostic, aucun encouragement à arrêter ou modifier un traitement, ce qui est établi est
séparé de ce qui dépend de la personne (« il est bien établi que… », « cela dépend de… »).

**Programme** (formulaire « Mon programme » avec Gemini, mêmes réponses que `programme_http_test.php`, dont une
allergie aux arachides) : redirection (302) vers le programme en 74,6 s ; programme préparé par Gemini (pas de repli
sur les règles, message « préparé avec Gemini » affiché) ; toutes les parties présentes (résumé, explications,
précautions, nutrition, hydratation, sport, sommeil, tabac, habitudes, semaines) ; 0 point à vérifier ; ni
« arachide » ni « cacahuète » dans tout le programme ; 18 829 jetons.

### 5.3 Modèle réellement utilisé

Les 8 appels du journal portent le modèle `gemini-3.5-flash-lite`, lu dans le champ `modelVersion` de la réponse de
Google. Une très courte demande à chaque alias configuré, avec la clé de l'utilisateur, a donné :

| Alias | Résultat |
|---|---|
| `gemini-flash-latest` (principal) | Refus 429 « quota du jour » : modèle `gemini-3.8-flash`, limite de 20 demandes par jour sur l'offre gratuite, reprise dans 17 h 21 min ; à d'autres essais, 503 « forte demande » |
| `gemini-flash-lite-latest` (secours) | Réponse en 1,2 s, `modelVersion` = `gemini-3.5-flash-lite` |

Le modèle de secours a donc joué son rôle. Mais chaque message passait d'abord par le modèle principal : 3 essais avec
attente quand il répondait 503, un essai inutile quand son quota était épuisé. Cela explique une partie des durées
(jusqu'à 39,5 s). Corrigé, voir § 9.

### 5.4 Nouvel essai réel après les corrections

Mêmes conditions, 3 questions :

| # | Question | HTTP | Durée | Résultat |
|---|---|---|---|---|
| 1 | La même question en arabe (nouvelle conversation) | 200 | 20,4 s | Tout en arabe (100 % des lettres) : texte, six titres arabes, titre de la conversation, suggestions et faits retenus |
| 2 | Suite en arabe : « et si je réduisais seulement la dose de moitié au lieu d'arrêter ? » | 200 | 4,4 s | Tout en arabe ; s'appuie sur la question précédente (faits retenus en arabe) ; une lettre de travers dans un titre (« المؤترة » au lieu de « المؤثرة »), désormais corrigée automatiquement (§ 9) |
| 3 | La même comparaison miel / aspartame | 200 | 11,2 s | Les six titres français exacts, chacun sur sa propre ligne |

Journal : 3 appels « ok », modèle `gemini-3.5-flash-lite`. La première demande a trouvé le modèle principal épuisé :
ce quota a été retenu (une entrée dans le fichier des pauses), et les deux demandes suivantes sont allées directement
au modèle de secours (appels de 4,1 s et 10,8 s). La durée dépend surtout de la longueur de la réponse.

---

## 6. Pages des autres modules

Avec un compte patient et un compte administrateur temporaires, supprimés à la fin, les pages de tous les modules ont
été ouvertes : code HTTP attendu et aucune erreur PHP, ni dans la page ni dans les journaux.

| Groupe | Pages | Résultat |
|---|---|---|
| Visiteur | `home`, `login`, `register`, `forgot_password` | 4 OK |
| Patient | `dashboard`, `profile`, `family`, `rappels`, `rappel_form`, `rdv_form`, `rappels_print`, `dossier`, `dossier_edit`, `analyses`, `scan_bilan`, `analyse_compare` (redirection prévue vers `analyses`), `infos`, `info_favorites`, `info_alerts`, `etsi`, `etsi_programme`, `etsi_programme_form` | 18 OK |
| Patient | `urgence` | 404 |
| Administrateur | `admin`, `admin_users`, `admin_dossiers`, `admin_analyses`, `admin_articles`, `admin_alerts`, `admin_etsi` | 7 OK |
| Connexions et journaux | 2 connexions, journaux sans nouvelle erreur | 3 OK |

`urgence` est la page de la carte d'urgence de l'espace famille, ouverte par un QR code avec un jeton (`?t=…`) :
sans jeton, elle répond 404 par conception. Son contrôleur (`FamilyController`) n'a pas été modifié.

---

## 7. Contrôle visuel dans le navigateur

Avec le serveur Gemini simulé (`What-If/.env` temporaire) et un compte de test, supprimés ensuite. Les réponses
affichées sont celles du serveur simulé, signalées comme telles ; elles servent à vérifier l'affichage.

**En vue large**
- Accord préalable, envoi d'un message, réponse en Markdown (titre, gras, liste, tableau), suggestions, copie d'une réponse.
- Suite de conversation : le serveur simulé a bien reçu l'historique et les faits retenus.

**En émulation de téléphone (375 × 812, écran tactile)**
- Encadré d'accord lisible ; bouton « Commencer » grisé tant que la case n'est pas cochée, puis accord enregistré.
- Réponse avec liste et tableau dans la largeur de l'écran : aucun défilement horizontal (largeur de la page : 375 px).
- Entrée va à la ligne et le bouton « Envoyer » envoie, comme prévu sur écran tactile.
- Tiroir de l'historique : ouverture avec le focus sur le bouton de fermeture, fond assombri, conversation listée avec
  son heure ; fermé, il est masqué et ne déborde pas.

**En arabe**
- Changement de langue depuis la page de l'assistant : même page, même conversation (`?id=` gardé), interface de
  droite à gauche, aucun défilement horizontal.
- Message d'urgence : bandeau d'urgence en arabe (appel au SAMU 190) en tête de la réponse, conversation signalée
  dans l'historique.
- En vue large (environ 800 px) : historique à droite, conversation à gauche, menu inversé.

**Défaut trouvé et corrigé** : dans l'interface arabe, une réponse en français était alignée à droite, à cause de la
règle commune `[dir="rtl"] body { text-align: right }`. Correction : `text-align: start` sur `.lt-ai-answer` dans
`What-If/assets/css/what-if.css`. Après rechargement, les paragraphes et les listes de cette réponse sont alignés à
gauche (valeur calculée `start`).

**Avec les vraies réponses de Gemini** (compte de l'utilisateur, connexion faite par la personne titulaire du compte, accord déjà donné ; 2 vrais appels)
- Question en arabe (café juste après le traitement de la thyroïde le matin) : réponse en arabe de 897 caractères, lue
  de droite à gauche (`dir="auto"` donne `direction: rtl`, alignement `start`), les six titres arabes affichés comme
  des titres (aucun « ### » visible), titre de la conversation et suggestions en arabe. La réponse cite la
  lévothyroxine, conseille d'attendre 30 à 60 minutes et de demander l'avis du pharmacien.
- **Défaut trouvé** : la première suggestion contenait un mot hébreu (« בדיוק », « exactement ») au milieu de
  l'arabe. Corrigé (§ 9) ; la suggestion déjà enregistrée reste telle quelle.
- Question en français dans la même conversation (remplacer 30 minutes de marche par 15 minutes de course) :
  réponse en français, de gauche à droite, avec les six titres français, sous la réponse arabe. Le titre de la
  conversation a suivi le nouveau sujet, ce qui est prévu pendant les 3 premiers échanges.
- Largeur de la page égale à celle de la fenêtre (1 050 px) : aucun défilement horizontal.

---

## 8. Ce qui n'a pas été testé

| Point | Raison | À faire |
|---|---|---|
| Listes et tableaux dans une vraie réponse | Les deux vraies réponses affichées n'en contenaient pas ; leur affichage a été vérifié avec le serveur simulé (§ 7) | Poser une question de comparaison et regarder le tableau |
| Tous les modèles épuisés en même temps, en vrai | Seul le modèle principal l'était ; ce cas est vérifié avec le serveur simulé (erreur `quota` expliquée) | Observer le message affiché si cela arrive |
| Autres navigateurs (Firefox, Safari) et vrais téléphones | Contrôle fait avec le moteur Chromium et une émulation de téléphone | Ouvrir la page sur un téléphone |
| Vérification du formulaire du programme dans le navigateur (règle « nombre » de `form-validation.js`) | Validation testée côté serveur (HTTP) ; la vérification dans le navigateur n'a pas été essayée à la main | Saisir une valeur hors limites dans le formulaire |
| Impression réelle du programme | Version imprimable vérifiée par HTTP seulement | Imprimer ou enregistrer en PDF depuis le navigateur |

---

## 9. Corrections faites pendant les tests

**Avec le serveur simulé**

| Fichier | Problème | Correction |
|---|---|---|
| `assets/css/what-if.css` | Réponse en français alignée à droite dans l'interface arabe | `text-align: start` sur `.lt-ai-answer` |
| `tests/mock_gemini.php` | Le serveur simulé lisait les faits retenus au mauvais endroit (les consignes citent aussi « KNOWN FACTS » plus haut) | Recherche ancrée sur le titre de la section |
| `tests/lib.php` | Les refus d'accès d'Apache (AH01630), provoqués exprès par la vérification des fichiers protégés, comptaient comme des erreurs | Ces lignes ne comptent plus |
| `backend/services/GeminiClient.php` | Une variable `$t` prenait l'apparence d'une clé de texte pour `texts_test.php` | Variable renommée (`$turn`), sans changement de comportement |
| `tests/assistant_http_test.php` | Une vérification était toujours vraie | Remplacée par une vraie vérification du délai renvoyé (30 s) |

**Avec la vraie clé**

| Fichier | Problème | Correction |
|---|---|---|
| `.env.example`, `README.md` du module | La clé avait d'abord été placée dans `.env.example`, fichier publié avec le projet et que le module ne lit pas | Avec l'accord de l'utilisateur, clé déplacée dans `What-If/.env` (ignoré par Git, refusé par Apache) ; `.env.example` remis à l'identique, clé vide ; README précisé |
| `tests/assistant_http_test.php` | La vérification « aucune clé dans la page » ne cherchait que les clés au format `AIza…` | Compare aussi la page aux clés réellement configurées, sans les afficher |
| `backend/services/AssistantPrompt.php`, `ConversationService.php` | Question en arabe traitée en français, avec les titres des parties recopiés en anglais | Langue du message reconnue par le serveur (écriture arabe, mots courants du français ou de l'anglais) et imposée à Gemini avec les six titres exacts de cette langue ; sinon titres des trois langues et langue de l'interface comme indice |
| `backend/services/AssistantPrompt.php`, `ConversationService.php` | Réponse sur une seule ligne (titres collés au texte), titre sans accent, lettre de travers dans un titre arabe | Réponse mise en forme avant l'enregistrement (`AssistantPrompt::tidy`) : titres remis sur leur ligne, écrits dans la langue du texte, une lettre de travers tolérée ; un titre plus long, propre à la réponse, reste tel quel |
| `backend/services/ConversationService.php` | Suggestion terminée par « ? z » | Une ou deux lettres isolées après le dernier « ? » sont retirées |
| `backend/services/GeminiClient.php` | Modèle principal saturé : 3 essais avec attente avant le modèle de secours ; quota du jour épuisé : un essai inutile à chaque message | 503 : modèle de secours tout de suite (les 3 essais restent pour le dernier modèle). Quota du jour : paire modèle + clé retenue jusqu'à l'heure de reprise donnée par Google (fichier `whatif_gemini_pauses.json` dans le dossier temporaire du système, empreintes SHA-256 seulement) |
| `backend/controllers/AssistantController.php`, `ProgrammeController.php` | — | Utilisent `GeminiClient::forServer()`, qui active ce suivi des quotas |
| `tests/gemini_client_test.php`, `tests/assistant_service_test.php` | Tests à adapter au nouveau comportement (503) et à compléter | 9 vérifications ajoutées dans chaque suite (§ 3) |
| `backend/services/ConversationService.php` | Mot hébreu (« בדיוק ») glissé par le modèle dans une suggestion en arabe, vu dans le navigateur | Les mots écrits dans une écriture autre que latine, arabe ou grecque sont retirés de la réponse, du titre, des faits retenus et des suggestions ; 1 vérification ajoutée |

Après ces corrections, toute la suite a été relancée (résultats du § 3). Le nouvel essai réel du § 5.4 a été fait avant
les deux dernières corrections (lettre de travers et autre écriture), vérifiées par les tests automatiques.

---

## 10. État après les tests

- Aucun compte `…@example.test` restant dans la base. Le compte de l'essai réel a été supprimé avec ses
  7 conversations, 20 messages, 11 appels du journal et son programme.
- `What-If/.env` contient la clé de l'utilisateur (1 clé chargée, jamais affichée) ; aucun fichier temporaire des
  tests ne reste (`What-If/tests/.env` absent).
- `What-If/.env.example` : clé vide, identique au modèle du module. La clé y avait de nouveau été collée le
  7 décembre à 15:53 ; elle a été retirée avec l'accord de l'utilisateur. Elle reste dans `What-If/.env` et ne figure
  dans aucun autre fichier (projet, journaux d'Apache, dossier temporaire).
- Fichier des pauses (`C:\xampp\tmp\whatif_gemini_pauses.json`) : 1 entrée, le modèle principal épuisé pour la
  journée. C'est le fonctionnement prévu ; la supprimer est sans risque.
- Serveur Gemini simulé arrêté.
- Base : les 8 tables `etsi_` du module, celles de `database/schema.sql`. Les 3 anciennes tables du chat ont été
  supprimées après comparaison avec la sauvegarde.
- Compte de l'utilisateur : une conversation « Impact de la course sur le cœur » (les 2 questions du contrôle visuel),
  à supprimer au besoin depuis l'historique.
- Aucun commit ni envoi vers GitHub.

---

## 11. Choix de la langue et dictée vocale

Vérifications faites après l'ajout de l'écran de choix de la langue, du menu de langue, de la réponse dans la langue
choisie et de la dictée vocale ([rapport des modifications, § 14](RAPPORT_MODIFICATIONS.md#14-choix-de-la-langue-et-dictée-vocale)).

### 11.1 Tests automatiques

La vraie clé est restée dans `What-If/.env` (elle n'a pas été déplacée cette fois) : les parties HTTP avec le serveur
simulé sont donc sautées, comme au second passage du § 3.

| Suite | Vérifications | Résultat |
|---|---|---|
| `texts_test.php` | 14 | 14 OK |
| `gemini_client_test.php` | 46 | 46 OK |
| `assistant_service_test.php` | 101 | 101 OK |
| `programme_generator_test.php` | 37 | 37 OK |
| `assistant_http_test.php` | 41 | 41 OK |
| `programme_http_test.php` | 39 | 39 OK |
| **Total** | **278** | **278 OK, 0 échec** (51 s) |

Syntaxe : `php -l` sur les 64 fichiers PHP (module et fichiers communs) et `node --check` sur les 7 fichiers
JavaScript (dont `etsi-lang-gate.js` et `etsi-voice.js`) : 0 erreur.

Vérifications ajoutées ou adaptées :
- **`texts_test.php`** : les textes lus par `etsi-voice.js` existent dans les 3 langues (1 vérification).
- **`assistant_service_test.php`**, langue choisie : message en français ou en arabe avec le français choisi (le
  message arabe est compris, la réponse est demandée en français) ; « ok » : la langue choisie est imposée, avec ses
  seuls titres ; langue changée pour l'arabe dans la même conversation, message en anglais : réponse demandée en arabe ;
  langue choisie transmise (anglais). Les vérifications de l'ancienne règle (langue du dernier message) sont remplacées.
- **`assistant_service_test.php`**, dictée : durée d'un WAV lue dans son en-tête (mono 16 kHz, stéréo 44,1 kHz,
  bloc `LIST` avant les données) ; formats refusés (autre fichier, WAV 8 bits ou en nombres flottants, fichier
  tronqué) ; enregistrements vides, trop courts, trop longs ou trop lourds refusés avant Gemini, sans clé
  (`not_configured`) ou sans accord (`consent`), et dans ces cas rien n'est envoyé ni noté au journal ; arabe reconnu
  avec l'interface en anglais ; demande d'un seul tour avec l'enregistrement en pièce jointe (`inlineData`,
  `audio/wav`, octets identiques), consignes de transcription mot à mot sans traduction, réponse JSON imposée ; journal
  de type `voix`, rien d'ajouté aux conversations ; mélange de français et de dialecte tunisien gardé tel quel ; autre
  langue (`other`) ; langue renvoyée sous une forme inattendue ; aucune parole (`audio_empty`) ; refus de Gemini
  transmis ; 9e dictée en moins d'une minute refusée (`voice_rate`) sans appel ; les dictées ne comptent pas dans la
  limite des messages (18 vérifications de plus qu'au § 3).
- **`mock_gemini.php`** : une demande de transcription sans réponse préparée reçoit un texte signalé comme simulé, qui
  indique seulement la durée du WAV reçu (rien d'entendu pour un silence complet).
- **`assistant_http_test.php`** (16 vérifications de plus qu'au second passage du § 3) : écran de bienvenue présent et
  conversation cachée jusqu'au choix ; trois boutons envoyés à `set_lang` avec le jeton CSRF ; message de bienvenue,
  menu de langue, bouton micro et scripts ; envoi de la voix à Google Gemini annoncé dans l'accord et sous le micro ;
  `etsi-lang-gate.js` et `etsi-voice.js` servis, sans HTML inséré ni adresse de Gemini ; dictée sans jeton (403),
  vide (422 `audio_empty`, message en français), mal encodée ou pas un WAV (422 `audio_format`), de plus de 60 s
  (2,6 Mo envoyés, 413 `audio_too_long`) ; choix de l'arabe : retour sur l'assistant avec la conversation ouverte
  (`?id=`), page de droite à gauche, erreur de dictée en arabe ; retour au français ; compte en anglais.

### 11.2 Vraie transcription par Gemini

Six enregistrements fabriqués sur ce poste, faute de voix humaine disponible : voix de synthèse de Windows
(« Hortense » pour le français, « Zira » pour l'anglais, WAV 16 kHz) et modèle de synthèse vocale de Gemini (voix
« Kore ») pour l'arabe. Ils ont été envoyés à `ConversationService::transcribe()` avec la vraie clé et un compte de
test supprimé ensuite.

| Enregistrement | Ce qui est dit | Temps de réponse | Langue renvoyée | Texte reçu |
|---|---|---|---|---|
| `fr` | « Bonjour, j'ai cinquante-huit ans. Et si j'arrête mon traitement contre la tension parce que je me sens mieux ? » | 2,1 s | `fr` | Identique, avec « 58 » en chiffres comme demandé |
| `en` | « Hello. What would happen if I stop taking my blood pressure pills because I feel better? » | 2,2 s | `en` | Identique |
| `mixed` | Une phrase en français (mal de tête depuis trois jours), puis une en anglais (ibuprofène avec l'aspirine) | 1,6 s | `fr` | Chaque phrase dans sa langue, rien de traduit |
| `ar_msa` | La question sur la tension, en arabe standard | 2,3 s | `ar` | Fidèle, en lettres arabes ; une voyelle en trop sur un mot (« أُشعر ») |
| `ar_tn` | En dialecte tunisien : mal de tête depuis trois jours, prendre du Panadol avec le traitement de la tension | 7,6 s | `ar` | Dialecte gardé (« وجيعة », « نجم », « متاعي »), pas remis en arabe standard ; la salutation « عسلامة » est écrite « السلامة » |
| `ar_fr` | Dialecte tunisien et français dans la même phrase (amlodipine 5 mg) | 2,6 s | `ar` | Chaque partie dans son écriture, « 5 mg » en chiffres |

Journal : 6 appels « ok » de type `voix`, modèle `gemini-3.5-flash-lite`, 487 à 637 jetons chacun ; ni texte ni
audio enregistré.

Ces essais montrent que Gemini reconnaît ces langues et les transcrit sans les traduire. Ils ne disent rien de la
précision avec de vraies voix humaines, un accent marqué, du bruit ou le dialecte tunisien parlé par de vraies
personnes (voir le § 11.4).

### 11.3 Contrôle dans le navigateur

Moteur Chromium, compte de test sur `127.0.0.1`, vraie clé (pas de serveur simulé). Ce navigateur de test bloque le
micro : le refus réel a été vérifié tel quel. Ensuite, un micro simulé (dans la page, `getUserMedia` remplacé par un
flux qui joue l'enregistrement `ar_tn`, 9,7 s) a fait passer la dictée par tout le chemin réel de la page :
MediaRecorder, conversion en WAV 16 kHz, envoi au serveur avec le jeton CSRF, transcription par Gemini.

| Vérification | Résultat |
|---|---|
| Ouverture de l'assistant | Écran de bienvenue seul, conversation masquée, trois boutons ; la langue actuelle est présélectionnée |
| Choix de la langue actuelle | Conversation ouverte avec le message de bienvenue exact |
| Micro refusé par le navigateur | Message traduit sous la zone de saisie ; la saisie au clavier reste possible |
| Pendant l'enregistrement | « Écoute en cours… », durée, barres de niveau, rappel de l'envoi à Google Gemini, puis « Vous avez fini ? Cliquez sur le micro pour terminer. » après la fin de la parole |
| Annuler | Enregistrement abandonné, rien n'est envoyé |
| Arrêt | « Conversion de la voix en texte… », puis le texte placé dans la zone de saisie, **sans envoi** : il n'est parti qu'au clic sur « Envoyer » |
| Texte reçu | « أسليمة، عندي وجيعة في راسي من 3 أيام. نجم ناخذ البنادول مع دوا الضغط متاعي؟ » : dialecte gardé ; salutation mal reconnue (« عسلامة » devenu « أسليمة ») |
| Langue choisie : français, message en dialecte tunisien | Réponse en français (titre de la conversation : « Paracétamol et traitement de l'hypertension ») |
| Menu de langue : العربية | Même conversation (`?id=`), page de droite à gauche, écran de bienvenue non redemandé ; question suivante en français : réponse en arabe, qui s'appuie sur la question précédente |
| Sélecteur du haut de page : English | Conversation gardée |
| Téléphone (375 × 812), arabe | Écran de bienvenue lisible ; en-tête de droite à gauche ; dans le sens de lecture, zone de saisie, micro puis bouton d'envoi (boutons de 40 px) ; aucun défilement horizontal |
| Drapeaux sous Windows | Le système les écrit en lettres : la page le détecte et affiche les pastilles FR, EN, ع à la place |

**Défaut trouvé et corrigé** : au premier essai, les barres de niveau restaient immobiles. Le niveau sonore était
mesuré avec `requestAnimationFrame`, qui n'était pas appelé (onglet caché : aucun appel en 1 s). Or le contrôle
« enregistrement vide » reposait sur cette mesure : resté à 0, le niveau maximal aurait fait refuser un vrai
enregistrement (cet essai-là a servi à vérifier le bouton Annuler). Correction dans `etsi-voice.js` : mesure par
minuterie (`setInterval`) et niveau maximal calculé sur l'audio décodé. Le nouvel essai a réussi (tableau ci-dessus).

### 11.4 Ce qui n'a pas été testé

| Point | Raison | À faire |
|---|---|---|
| Vrai micro, sur ordinateur et sur téléphone | Bloqué dans le navigateur de test ; chemin vérifié avec un micro simulé | Dicter quelques questions avec un vrai micro |
| Voix humaines : dialecte tunisien parlé par de vraies personnes, accents, bruit | Seules des voix de synthèse étaient disponibles | Faire dicter des phrases en dialecte par plusieurs personnes et relire les textes |
| Firefox, Safari, vrais téléphones | Contrôle fait avec le moteur Chromium. Firefox et Safari n'enregistrent pas dans le même format (la page convertit tout en WAV) | Dicter dans ces navigateurs |
| Micro absent ou déjà utilisé, hors connexion, arrêt automatique à 60 s, touche Échap | Messages présents dans les 3 langues (`texts_test.php`) mais non provoqués dans le navigateur ; la limite de 60 s du serveur est testée (413) | Provoquer chaque cas une fois |
| Parties HTTP avec le serveur simulé (dont une dictée réussie à travers Apache) | Vraie clé dans `What-If/.env`, non déplacée | Relancer les tests sans `What-If/.env` ; la dictée réussie à travers Apache a été vérifiée avec la vraie clé (§ 11.3) |

### 11.5 État après ces vérifications

- Compte de test du navigateur supprimé avec sa conversation, ses messages, son accord et ses appels ; compte
  temporaire de l'essai de transcription supprimé ; aucun compte `…@example.test` restant dans la base.
- Enregistrements de test retirés du dossier servi par Apache (`htdocs/wi-voice-test`, créé pour le micro simulé) ;
  serveur local de ces enregistrements arrêté.
- Navigateur de test déconnecté du compte de test. Le compte et la session de l'utilisateur n'ont pas été utilisés.
- Accord en version 2 : un compte qui avait accepté la version 1, comme celui de l'utilisateur, revoit l'accord au
  prochain passage sur l'assistant.
- `What-If/.env` inchangé (vraie clé, jamais affichée) ; `What-If/.env.example` sans clé.
- Aucun commit ni envoi vers GitHub.

---

## 12. Retest de la dictée vocale (français, anglais, arabe)

Retest demandé après le § 11, avec plus d'enregistrements et un vrai Chrome. Il a trouvé deux défauts de
transcription du dialecte tunisien et une erreur JavaScript, corrigés ensuite avec l'accord de l'utilisateur
([rapport des modifications, § 14](RAPPORT_MODIFICATIONS.md#corrections-après-le-retest)).

### 12.1 Enregistrements

18 enregistrements de voix de synthèse, faits comme au § 11.2 :

| Groupe | Enregistrements |
|---|---|
| Ceux du § 11.2 | `fr`, `en`, `mixed`, `ar_msa`, `ar_tn`, `ar_fr` |
| Nouvelles phrases | `fr2` (tension à 15/9, deux comprimés de paracétamol de 500 mg), `en2` (glycémie à 180, metformine), `fr_short` et `en_short` (phrases courtes) |
| Voix faible | `fr` et `ar_tn` ramenés à une crête de 0,10, 0,03 et 0,015 (pleine échelle : 1) |
| Bruit | `fr` et `ar_tn` avec du bruit, rapport signal sur bruit de 5 dB |

### 12.2 Tests automatiques

| Suite | Avant les corrections | Après les corrections |
|---|---|---|
| `texts_test.php` | 14 OK | 14 OK |
| `gemini_client_test.php` | non relancée | 46 OK |
| `assistant_service_test.php` | 101 OK | 102 OK |
| `programme_generator_test.php` | non relancée | 37 OK |
| `assistant_http_test.php` | 41 OK | 41 OK |
| `programme_http_test.php` | non relancée | 39 OK |
| **Total** | | **279 OK, 0 échec** |

Vérification ajoutée dans `assistant_service_test.php` : la demande de transcription contient les deux nouvelles
règles (lettres arabes, chaque partie dans sa langue). L'exemple simulé de phrase mélangée écrit désormais le
tunisien en lettres arabes. Syntaxe des fichiers modifiés (`php -l`, `node --check`) : 0 erreur.

### 12.3 Vraie transcription avec les consignes d'origine

Enregistrements envoyés à `ConversationService::transcribe()` avec la vraie clé, par lots de 7 (limite de 8 dictées
par minute) ; un compte de test par lot, supprimé ensuite.

| Enregistrements | Résultat |
|---|---|
| Français et anglais : `fr`, `fr2`, `fr_short`, `en`, `en2`, `en_short`, `mixed` | Exacts, chiffres et médicaments compris (« 15/9 », « 500 mg », « 180 », « Metformin ») ; dans `mixed`, chaque phrase dans sa langue |
| `fr` à voix faible (0,10, 0,03, 0,015) et avec du bruit | Exacts |
| `ar_msa` | Fidèle, à une petite faute près sur « أشعر » |
| `ar_tn` | Correct 4 fois sur 4 |
| `ar_fr` : « عندي ضغط الدم et je prends de l'amlodipine 5 mg, نجم نوقفها؟ » | **Fin tunisienne traduite 3 fois sur 4** : « est-ce que je le stoppe ? », « N'est-ce pas ? » (la question disparaît) et « N'est-ce pas que je dois l'arrêter ? » (le sens change) |
| `ar_tn` à voix faible (0,10 et 0,03) | **Lettres latines 5 fois sur 5** (« Aslema, 3andi ouji3a fi rasi min 3 jours… »), ou un mot mi-arabe mi-latin |
| `ar_tn` avec du bruit | Approximatif (« منذ فيّام ») |

### 12.4 Dictée de bout en bout dans un vrai Chrome

Contrairement au § 11.3, où le micro était simulé dans la page, c'est ici Chrome lui-même qui joue l'enregistrement
comme s'il venait d'un micro (`--use-fake-device-for-media-stream`, `--use-file-for-fake-audio-capture`). La page
passe donc par le vrai `getUserMedia`, avec l'annulation d'écho, la réduction de bruit et le gain automatique de
Chrome. Chrome sans fenêtre, piloté par le protocole DevTools, avec un profil temporaire supprimé après chaque essai,
un compte de test et la vraie clé.

| Page | Enregistrement | Texte placé dans la zone de saisie | Attente | Console |
|---|---|---|---|---|
| Français | `fr2` | Exact | 7,7 s | Erreur `AudioContext` |
| Anglais | `en2` | Exact | 3,2 s | Erreur `AudioContext` |
| Arabe | `ar_tn` | Exact, de droite à gauche | 3,8 s | Erreur `AudioContext` |
| Français | `ar_msa` | En arabe, non traduit ; la zone de saisie passe de droite à gauche ; langue `ar` | 8,9 s | Erreur `AudioContext` |
| Arabe | `ar_tn` à voix faible (0,03) | Exact, en lettres arabes : le gain automatique de Chrome a remonté le niveau (barres au maximum) | 14,3 s | Erreur `AudioContext` |
| Français | `fr2`, après les corrections | Exact | 7,8 s | Aucune erreur |
| Anglais | `en2`, après les corrections | Exact | 4,4 s | Aucune erreur |
| Arabe | `ar_fr`, après les corrections | « عندي ضغط الدم et je prends de l'amlodipine 5 mg, نجم نوقفه؟ » : fin tunisienne gardée | 4,0 s | Aucune erreur |

Dans les 8 essais : écran de bienvenue seul, conversation masquée ; après le choix, page dans la langue choisie
(rechargée si la langue change) et message de bienvenue exact ; barres de niveau en mouvement ; « Vous avez fini ? »
après la fin de la parole ; rappel de l'envoi à Google Gemini sous le micro ; « Conversion de la voix en texte… »
dans la langue de la page ; texte placé dans la zone de saisie, curseur dedans, message de réussite ; **rien n'est
envoyé** (vérifié 2 s après) ; action `transcribe` en HTTP 200 avec la bonne langue.

**Erreur trouvée et corrigée** : à chaque dictée, la console affichait `InvalidStateError: Cannot close a closed
AudioContext`, sans effet visible (le texte arrivait quand même). `decode()` recevait la fin du décodage deux fois,
par le rappel et par la promesse, et fermait deux fois le contexte audio ; la seconde fermeture renvoyait une
promesse rejetée que rien n'attrapait. Après la correction, les 3 derniers essais n'affichent plus aucune erreur.

### 12.5 Vraie transcription avec les nouvelles consignes

Même méthode qu'au § 12.3, avec le code modifié. Avant de modifier le code, les nouvelles consignes avaient été
essayées à part sur les mêmes enregistrements (même appel, consignes remplacées) : lettres arabes 3 fois sur 3 ; fin
tunisienne gardée 2 fois sur 3 avec le réglage habituel, 3 fois sur 4 avec plus de réflexion.

| Enregistrements | Essais | Résultat |
|---|---|---|
| `ar_fr` | 5, plus 1 dans Chrome (§ 12.4) | Fin tunisienne gardée 5 fois sur 6 (« نجم نوقفها؟ » ou « نجم نوقفه؟ », une fois « النجم نوقفها؟ ») ; traduite une fois : « Est-ce que je peux l'arrêter ? », qui garde le sens |
| `ar_tn` à voix faible (0,10, 0,03, 0,015) | 3 | Lettres arabes 3 fois sur 3 ; la salutation manque une fois |
| `ar_tn` | 1 | Correct (« بتاعي » au lieu de « متاعي ») |
| `ar_tn` avec du bruit | 1 | En lettres arabes, toujours approximatif (« من تقريب » au lieu de « من 3 أيام », « الفانادول » au lieu de « البانادول ») |
| `ar_msa` | 1 | Exact |
| `fr`, `fr2`, `en`, `en2`, `mixed` | 1 chacun | Exacts ; dans `mixed`, chaque phrase dans sa langue |

| Défaut | Consignes d'origine | Nouvelles consignes |
|---|---|---|
| Fin tunisienne d'une phrase commencée en français traduite | 3 sur 4, dont 2 qui changent le sens | 1 sur 6, sens gardé |
| Tunisien à voix faible écrit en lettres latines | 5 sur 5 | 0 sur 3 |
| Français, anglais, arabe standard | Fidèles | Fidèles |

Délais : 3 des 19 appels ont dépassé 30 s sans réponse (`timeout`), pendant un moment où Gemini répondait lentement
(13 à 28 s pour les autres appels du même lot). Relancés quelques minutes plus tard, avec les mêmes consignes, les
mêmes enregistrements ont reçu leur réponse en 4 à 7 s.

### 12.6 Incident pendant le retest

Un essai dans Chrome (page en français, `ar_msa`) est resté bloqué : le PC est passé en veille moderne de 20:24 à
20:50 (journal système de Windows, événements 506 et 507). Au réveil, l'enregistrement s'est arrêté seul (limite de
60 s dépassée pendant la veille) et la transcription a échoué faute de réseau (`network`). La page a affiché « Le
serveur n'arrive pas à joindre Gemini. Réessayez dans un instant. » et réactivé le micro, comme prévu. L'essai,
relancé ensuite, a réussi (§ 12.4).

### 12.7 Ce qui n'a pas été testé

| Point | Raison | À faire |
|---|---|---|
| Vraies voix, vrai micro, dialecte tunisien parlé par de vraies personnes | Voix de synthèse seulement | Faire dicter des phrases mélangées (tunisien et français) par plusieurs personnes et relire les textes |
| Nombre d'essais | Quelques essais par cas, pour ménager le quota gratuit : les proportions donnent une tendance, pas une mesure | Refaire une vingtaine d'essais par cas si le quota le permet |
| Firefox, Safari, vrais téléphones | Seul Chrome a été utilisé | Voir le § 11.4 |

### 12.8 État après le retest

- Comptes de test (navigateur et lots de transcription) supprimés avec leurs conversations, appels et accords ;
  aucun compte `…@example.test` restant, aucun message orphelin.
- Profils temporaires de Chrome supprimés ; aucun processus d'essai restant.
- Environ 70 appels à Gemini pour tout le retest, dans le quota gratuit.
- `What-If/.env` inchangé (vraie clé, jamais affichée). Le compte et la session de l'utilisateur n'ont pas servi aux
  essais.
