# Rapport des modifications — Module 5 « Et si… » (What-If)

| | |
|---|---|
| Date | 7 décembre 2026 |
| Module | 5 « Et si… » (What-If), dossier `What-If/` |
| Responsable | Yassine |
| Installation et configuration | [`../README.md`](../README.md) |
| Tests exécutés | [`RAPPORT_TESTS.md`](RAPPORT_TESTS.md) |

## Sommaire

1. [Résumé](#1-résumé)
2. [Audit de départ](#2-audit-de-départ)
3. [Suppression de « Mes scénarios What If… »](#3-suppression-de--mes-scénarios-what-if-)
4. [Retrait de l'ancien chat du coach](#4-retrait-de-lancien-chat-du-coach)
5. [Nouvel assistant What-If (Google Gemini)](#5-nouvel-assistant-what-if-google-gemini)
6. [Programme bien-être](#6-programme-bien-être)
7. [Interface](#7-interface)
8. [Backoffice](#8-backoffice)
9. [Base de données](#9-base-de-données)
10. [Fichiers communs modifiés](#10-fichiers-communs-modifiés)
11. [Sécurité et confidentialité](#11-sécurité-et-confidentialité)
12. [Bilan des fichiers du module](#12-bilan-des-fichiers-du-module)
13. [Sauvegarde et points ouverts](#13-sauvegarde-et-points-ouverts)
14. [Choix de la langue et dictée vocale](#14-choix-de-la-langue-et-dictée-vocale)

---

## 1. Résumé

- **« Mes scénarios What If… » est supprimé** : pages, code, textes, routes, tables et liens du backoffice.
  Aucune référence ne reste dans le code ni dans la base.
- **L'ancien chat du coach est remplacé** par un assistant conversationnel relié à **Google Gemini** (offre
  gratuite). Gemini est appelé uniquement par le serveur ; la clé n'est jamais écrite dans le code.
- **Le programme bien-être et son suivi sont gardés.** Le questionnaire du chat devient un formulaire. Le
  programme est rédigé par Gemini puis vérifié par PHP, ou construit par les règles de LabTrack.
- **Le backoffice est refait** : état de Gemini, chiffres de l'assistant et des programmes, catalogue d'aliments.
- **Les tests sont réécrits** : 6 suites automatiques et un serveur Gemini simulé.
- **Essai réel avec la clé de l'utilisateur** : 10 réponses de l'assistant et 1 programme réussis ; les défauts de
  forme trouvés (langue d'une question en arabe, titres) et le temps perdu sur un modèle épuisé sont corrigés.
- **Documentation** : README du module réécrit, `.env.example` sans clé, ce rapport et le rapport des tests.
- **Choix de la langue et dictée vocale** ([§ 14](#14-choix-de-la-langue-et-dictée-vocale)) : écran de choix de la
  langue à l'ouverture de l'assistant, menu pour en changer sans perdre la conversation, réponses toujours dans la
  langue choisie, dictée au micro transcrite par Gemini dans la langue parlée, sans traduction ni envoi automatique.

---

## 2. Audit de départ

| Partie | État constaté | Décision |
|---|---|---|
| Scénarios « je continue » / « je change » | 7 habitudes, indice d'équilibre de 0 à 100, graphiques, plan d'étapes hebdomadaires, bibliothèque de conseils gérée par l'administrateur, version imprimable | Supprimée, comme demandé |
| Chat du coach | Conversation guidée par le questionnaire du programme. Compréhension des messages par un vocabulaire prédéfini (`CoachNlu`, `config/coach_comprehension.php`). Après le programme, réponses construites par des règles (`CoachRuleChat`) ; une question médicale était renvoyée vers un professionnel, sans analyse. Service d'IA commun facultatif (`CoachAi`). | Remplacé par l'assistant What-If |
| Programme, suivi, estimations, programme des règles, catalogue d'aliments | Fonctionnels (`CoachCalculator`, `CoachRuleGenerator`, modèles et pages) | Gardés et adaptés |
| Lien avec le dossier médical | Lecture seule, par l'API publique du module Dossier médical (`MedicalContext`) | Gardé, pour pré-remplir le formulaire du programme |
| Organisation | PHP sans framework, MVC avec `index.php?page=`, PDO avec requêtes préparées, politique CSP stricte, 3 langues, gabarits de l'équipe | Gardée |

---

## 3. Suppression de « Mes scénarios What If… »

| Élément | Retiré |
|---|---|
| Pages du patient | `pages/front/etsi.php` (liste des scénarios), `etsi_form.php`, `etsi_view.php`, `etsi_step_form.php`, `etsi_print.php` |
| Pages de l'administrateur | `pages/back/etsi_conseils.php`, `etsi_conseil_form.php` |
| Code | `backend/controllers/EtsiController.php`, `backend/models/ScenarioModel.php`, `EtapeModel.php`, `ConseilModel.php`, `config/etsi_conseils.php` (bibliothèque de conseils de départ), `components/medical_context.php` (panneau « Depuis mon dossier médical » des scénarios) |
| Textes | `config/lang/scenarios_fr.php`, `scenarios_en.php`, `scenarios_ar.php` |
| Routes | `etsi_form`, `etsi_view`, `etsi_delete`, `etsi_print`, `etsi_step_form`, `etsi_step_toggle`, `etsi_step_delete`, `admin_etsi_conseils`, `admin_etsi_conseil`, `admin_etsi_conseil_toggle`, `admin_etsi_conseil_delete`. La route `etsi` ouvre désormais l'assistant. |
| Tables | `etsi_scenario`, `etsi_etape`, `etsi_conseil`, supprimées après sauvegarde |
| Tests | `tests/scenario_pages_http_test.php` |

Vérification : les noms des tables, des routes et des classes retirées ont été recherchés dans tout le projet,
sans résultat. Le mot « scenario » ne reste que dans les consignes de l'assistant, au sens d'une situation
« Et si… » à analyser.

---

## 4. Retrait de l'ancien chat du coach

| Élément | Retiré |
|---|---|
| Page et JavaScript | `pages/front/etsi_coach.php`, `assets/js/etsi-coach.js` |
| Code | `backend/controllers/CoachController.php`, `backend/models/CoachSessionModel.php`, `backend/services/CoachAi.php`, `CoachNlu.php`, `CoachRuleChat.php`, `config/coach_comprehension.php` |
| Textes | `config/lang/chat_fr.php`, `chat_en.php`, `chat_ar.php` |
| Routes | `etsi_coach`, `etsi_coach_api` |
| Tests | `tests/coach_chat_http_test.php`, `coach_chat_test.php`, `coach_hints_test.php`, `coach_nlu_test.php` |
| Documentation | `docs/ETSI_COACH.md` (décrivait les scénarios et l'ancien chat) |
| Tables | `etsi_coach_session`, `etsi_coach_message`, `etsi_coach_appel` : plus utilisées par le code, supprimées après sauvegarde (voir [§ 13](#13-sauvegarde-et-points-ouverts)) |

Les pages du programme (`etsi_programme`, `etsi_programme_print`, `etsi_programme_week`, `etsi_programme_delete`,
`etsi_suivi_delete`) gardent leur adresse ; elles passent de `CoachController` à `ProgrammeController`.

---

## 5. Nouvel assistant What-If (Google Gemini)

### Fonctionnement

| Besoin | Réponse apportée |
|---|---|
| Langage naturel | Message libre de 2 000 caractères au plus : fautes de frappe, abréviations, phrases incomplètes, mélange de langues et dialecte tunisien sont compris par Gemini. |
| Contexte et suivi | Les 20 derniers messages repartent vers Gemini comme une vraie conversation, avec les faits retenus (12 au plus : âge, traitements, valeurs mesurées, scénario en cours…), que Gemini met à jour à chaque réponse. Les questions de suite (« et si je l'arrête ? ») sont comprises. |
| Plusieurs conversations | Historique des 50 conversations les plus récentes, titre choisi automatiquement, reprise, suppression, nouvelle conversation. |
| Langues | Réponse dans la langue choisie par l'utilisateur (écran de bienvenue ou menu, voir le [§ 14](#14-choix-de-la-langue-et-dictée-vocale)) : français, anglais ou arabe, même si le message est écrit dans une autre langue. Le serveur impose cette langue à Gemini pour la réponse, ses titres, le titre de la conversation, les faits retenus et les suggestions. Première version : réponse dans la langue du dernier message, reconnue par le serveur (règle remplacée au § 14). Un mot glissé par le modèle dans une autre écriture (hébreu, cyrillique…) est retiré avant l'enregistrement. |
| Longueur adaptée | Quelques phrases pour une salutation ou une question simple ; une réponse structurée pour une analyse. |
| Analyse « Et si… » | Six parties : compréhension de la situation, conséquences possibles (court et long terme), risques, facteurs qui changent la situation, précautions, conclusion, avec des titres fixes dans chaque langue. Ce qui est établi est séparé de ce qui est possible ou incertain ; un petit tableau compare deux scénarios si besoin. Avant l'enregistrement, une réponse mal mise en forme est corrigée (titre collé au texte, titre dans une autre langue que le texte ou avec une lettre de travers). |
| Questions de précision | 2 ou 3 questions courtes quand une information change vraiment la réponse (quel médicament, quelle dose, depuis quand), avec une première réponse générale si possible. |
| Cadre médical | Jamais de diagnostic ni de prescription ; jamais d'encouragement à arrêter, réduire ou modifier un traitement sans avis médical ; en cas d'urgence possible, la réponse commence par l'appel au SAMU (190), un bandeau rouge s'affiche et la conversation est signalée. |
| Aucune réponse toute faite | Chaque réponse vient de Gemini. Si Gemini ne répond pas, la page affiche un message expliqué selon l'erreur (quota, limite, clé, délai…) et propose de réessayer ; rien n'est enregistré et aucune réponse n'est inventée. |

### Fichiers ajoutés

| Fichier | Rôle |
|---|---|
| `backend/services/GeminiConfig.php` | Réglages : variable d'environnement, puis `What-If/.env`, puis la clé commune `config/ai.local.php`. Bornes des valeurs, modèle principal et modèles de secours, adresse de l'API limitée à celle de Google (ou à une adresse locale pour les tests). |
| `backend/services/GeminiClient.php` | Appel REST `generateContent` (version `v1beta`) avec curl, clé dans l'en-tête `x-goog-api-key`. Nouveaux essais selon l'erreur, clés multiples, modèles de secours, lecture des erreurs de Google, réponse JSON imposée par un schéma ; quota du jour épuisé retenu jusqu'à l'heure de reprise (empreintes seulement, dans le dossier temporaire du système). |
| `backend/services/AssistantPrompt.php` | Consignes de l'assistant (structure médicale, sécurité, langue, longueur), langue reconnue du message, titres des six parties dans les 3 langues, schéma JSON de ses réponses et mise en forme des réponses reçues. |
| `backend/services/ConversationService.php` | Validation du message, accord, limites par compte, historique et faits retenus, enregistrement en transaction, journal des appels sans contenu, statistiques du backoffice. |
| `backend/controllers/AssistantController.php` | Page de l'assistant et API JSON (`state`, `open`, `send`, `delete`, `consent`, `withdraw`) : connexion, jeton CSRF dans l'en-tête, codes HTTP et messages traduits. |
| `backend/models/ConversationModel.php`, `MessageModel.php` | Entités conversation et message. |
| `pages/front/etsi_assistant.php`, `assets/js/etsi-assistant.js` | Interface de l'assistant. |
| `config/lang/assistant_fr.php`, `assistant_en.php`, `assistant_ar.php` | Textes de l'assistant dans les 3 langues. |
| `.env.example` | Modèle de configuration de Gemini, sans clé. |
| `.htaccess` | Apache ne sert directement que les fichiers de `assets/` (jamais `.env`, le PHP, le SQL ni la documentation). |

### Intégration de Gemini

- Modèle par défaut `gemini-flash-latest`, secours `gemini-flash-lite-latest` ; changement par `GEMINI_MODEL`
  et `GEMINI_FALLBACK_MODELS`, sans toucher au code.
- Consignes dans `systemInstruction`, conversation en plusieurs tours, réponse imposée par `responseSchema`
  (urgence, réponse, titre, faits retenus, suggestions), niveau de réflexion réglable (`thinkingConfig`).
- Erreurs traitées une par une : limite par minute (courte attente puis nouvel essai), quota du jour (clé suivante
  puis modèle de secours ; la paire modèle + clé n'est plus essayée avant l'heure de reprise donnée par Google),
  service saturé (modèle de secours tout de suite ; 3 essais avec attente croissante sur le dernier modèle), réseau
  (3 essais avec attente croissante), délai dépassé, modèle introuvable, réponse coupée ou illisible, clé refusée,
  demande bloquée, région non prise en charge.
- Essai réel avec la clé gratuite de l'utilisateur (voir le rapport des tests) : le modèle principal
  (`gemini-flash-latest`, soit `gemini-3.8-flash`, 20 demandes par jour) était épuisé ou saturé, et toutes les
  réponses sont venues du modèle de secours (`gemini-3.5-flash-lite`). Les défauts de forme relevés dans ces
  réponses (langue d'une question en arabe, titres) ont été corrigés et vérifiés par un nouvel essai réel.
- Limites par compte : 5 messages par minute et 60 réponses sur 24 heures (réglables), 5 programmes rédigés par
  Gemini par 24 heures.
- Le détail (emplacements de la clé, réglages, tableau des erreurs) est dans le
  [README du module](../README.md#2-installer-et-configurer-gemini).

---

## 6. Programme bien-être

| Élément | Changement |
|---|---|
| Questionnaire | Le chat guidé est remplacé par un formulaire (`pages/front/etsi_programme_form.php`, `assets/js/etsi-programme-form.js`) : 28 questions en 7 groupes, questions masquées quand elles ne s'appliquent pas, réponses proposées depuis le dossier médical avec un badge, vérification dans le navigateur puis par PHP. |
| Préparation | `backend/services/ProgrammeGenerator.php` : estimations par PHP (`CoachCalculator`), rédaction par Gemini avec un schéma JSON, vérification par PHP (7 jours, nombre de semaines, calories à 10 % près, aliments à éviter) avec une seconde chance pour corriger. Sinon, ou en cas d'échec : programme des règles (`CoachRuleGenerator`), avec la même structure. Si un écart de calories ou un aliment à éviter reste après la correction, le programme est gardé et les points à vérifier sont montrés à l'utilisateur. |
| Pages | `backend/controllers/ProgrammeController.php` (formulaire, programme, suivi, impression, semaines, suppressions) et `pages/front/etsi_programme_page.php` (page en 2 parties : programme et suivi). |
| Gardés | Calculs, programme des règles, suivi quotidien, version imprimable, catalogue d'aliments. |

---

## 7. Interface

- **Charte graphique de LabTrack** : gabarits de l'équipe (Novena pour le frontoffice, backoffice commun), couleurs
  et composants existants du projet, icônes IcoFont, classes préfixées `lt-` comme le reste du projet.
- **Assistant** : historique à gauche (dans un tiroir sur mobile), nouvelle conversation, indicateur de réflexion
  (message plus précis après 9 s puis 30 s), réponses en Markdown (titres, gras, listes, tableaux) rendues sans
  jamais interpréter de HTML, suggestions de questions, copie d'une réponse, bouton « Réessayer » avec le délai
  d'attente, compteur de caractères, accord préalable avant le premier message.
- **Clavier** : Entrée envoie et Maj + Entrée va à la ligne ; sur écran tactile, Entrée va à la ligne et le bouton envoie.
- **Responsive et arabe** : mise en page adaptée au téléphone, interface de droite à gauche en arabe. Une réponse
  dont la langue diffère de l'interface garde son propre sens de lecture et son alignement (`dir="auto"`,
  `text-align: start`).
- **Accessibilité** : zone de messages annoncée (`role="log"`), boutons nommés, focus déplacé à l'ouverture du tiroir,
  animations réduites si le système le demande.

---

## 8. Backoffice

- `admin_etsi` : bandeau d'état de Gemini (clé présente ou non, modèle), chiffres de l'assistant (conversations,
  comptes, questions, urgences signalées, appels des dernières 24 heures, erreurs par code, temps de réponse moyen),
  chiffres des programmes, catalogue d'aliments (ajout, modification, suppression, recherche, filtre, tri, activation).
- L'administrateur ne voit jamais le contenu d'une conversation, les réponses au formulaire ni le suivi d'un patient.
- Pages retirées : statistiques des scénarios et bibliothèque de conseils (`admin_etsi_conseils` et suivantes).

---

## 9. Base de données

| Table | État |
|---|---|
| `etsi_ia_conversation`, `etsi_ia_message`, `etsi_ia_appel`, `etsi_ia_accord` | **Créées** : conversations, messages, journal des appels à Gemini (sans contenu), accord de l'utilisateur. Liées à `utilisateur` avec `ON DELETE CASCADE`. |
| `etsi_coach_programme`, `etsi_coach_suivi`, `etsi_coach_categorie`, `etsi_coach_aliment` | **Gardées**, structure inchangée. |
| `etsi_scenario`, `etsi_etape`, `etsi_conseil` | **Supprimées** après sauvegarde. |
| `etsi_coach_session`, `etsi_coach_message`, `etsi_coach_appel` | **Supprimées** après sauvegarde : le code ne les utilisait plus et aucune autre table n'y faisait référence (seule `etsi_coach_message` dépendait de `etsi_coach_session`). |

Les nouvelles tables sont créées au premier passage sur le module (`ConversationService::ensureTables`) et décrites
dans `database/schema.sql`. Depuis la dictée (§ 14), `etsi_ia_appel.type` accepte aussi `voix` ; une base existante
est mise à jour au premier passage (`ALTER TABLE … MODIFY type ENUM('assistant','programme','voix')`).

---

## 10. Fichiers communs modifiés

Le module reste dans `What-If/`. Hors de ce dossier, seules ces lignes de branchement ont été ajoutées ou modifiées
(état par rapport au dépôt Git) :

| Fichier | Lignes | Modification |
|---|---|---|
| `index.php` | +1 | Chargement de `What-If/bootstrap.php`. |
| `config/routes.php` | +3 / −1 | Ajout des routes de `What-If/config/routes.php`. |
| `controllers/AuthController.php` | +7 / −3 | Textes lus aussi dans `<Module>/config/lang/` ; pages du module ajoutées aux pages de retour après un changement de langue. |
| `views/front/includes/navbar.php` | +1 | Lien « Et si… » du menu. |
| `views/front/user_space.php` | +1 / −1 | Lien de la carte « Et si… » de « Mon espace ». |
| `views/back/partials/sidebar.php` | +2 / −3 | Lien du module dans le menu du backoffice (à la place de l'entrée « bientôt »). |
| `assets/js/form-validation.js`, `views/helpers.php` | +13, +1 | Règle « nombre entre un minimum et un maximum » et son message, pour les formulaires du programme. |
| `README.md` (racine) | 1 ligne | Description du module 5 dans le tableau des modules (les scénarios n'y figurent plus). |

---

## 11. Sécurité et confidentialité

- Clé API : jamais dans le code, le JavaScript ni `.env.example` ; lue côté serveur seulement ; `What-If/.env` et
  `config/ai.local.php` exclus de Git et refusés par Apache.
- Accord explicite avant le premier envoi vers Google, versionné et révocable.
- Aucune identité envoyée à Gemini (ni nom, ni e-mail, ni identifiant de compte).
- Chaque requête filtre sur le compte connecté : une conversation ou un programme d'un autre compte est introuvable.
- Journal des appels sans le texte des messages ; backoffice limité à des chiffres globaux.
- Suivi des quotas épuisés (`whatif_gemini_pauses.json`, dossier temporaire du système, hors du projet) : empreintes
  SHA-256 de l'adresse, du modèle et de la clé, jamais la clé elle-même.
- Jeton CSRF sur chaque action, connexion obligatoire, rôle administrateur pour le backoffice.
- Textes reçus insérés comme du texte (jamais `innerHTML`), aucun JavaScript dans les pages (politique CSP).
- Dictée (§ 14) : envoi de la voix à Google Gemini annoncé dans l'accord (version 2) et sous le micro ; voix jamais
  conservée (ni fichier, ni base) ; 60 s et 2,2 Mo au plus, vérifiés par le serveur avant tout appel ; 8 dictées par
  minute et 100 sur 24 heures par compte ; micro demandé seulement au clic et coupé dès la fin de l'enregistrement.

---

## 12. Bilan des fichiers du module

Comparaison avec la sauvegarde d'avant la reconstruction :

| | Nombre |
|---|---|
| Fichiers retirés | 33 (listés aux § 3 et 4) |
| Fichiers ajoutés | 27 : 25 fichiers de code, de configuration, de textes, de pages et de tests (dont 5 fichiers de tests et le serveur Gemini simulé), et les 2 rapports de `docs/` |
| Fichiers gardés | 43, dont 31 mis à jour (README, routes, schéma, styles, textes, backoffice, pages du programme, outils de test) et 12 inchangés |

Tests ajoutés : `assistant_service_test.php`, `assistant_http_test.php`, `gemini_client_test.php`,
`programme_generator_test.php`, `programme_http_test.php` et le serveur simulé `mock_gemini.php`.

Ces nombres datent de la reconstruction. Le § 14 a ajouté 2 fichiers (`assets/js/etsi-lang-gate.js`,
`assets/js/etsi-voice.js`) et mis à jour des fichiers déjà comptés.

---

## 13. Sauvegarde et points ouverts

**Sauvegarde** (hors du dépôt) : `Documents\LabTrack-backups\what-if-avant-reconstruction-2026-12-07\`
- `What-If.zip` : copie complète du dossier `What-If/` d'avant la reconstruction ;
- `tables_scenarios_et_ancien_chat.sql` : `etsi_scenario`, `etsi_etape`, `etsi_conseil`, `etsi_coach_session`,
  `etsi_coach_message`, `etsi_coach_appel` (structure et données) ;
- `tables_programme_et_catalogue.sql` : tables du programme, du suivi et du catalogue.

Les 6 tables supprimées (scénarios et ancien chat) peuvent être recréées avec leurs données en important
`tables_scenarios_et_ancien_chat.sql` dans la base `labtrack` (phpMyAdmin, onglet « Importer »). Avant la suppression des tables de l'ancien chat, leur contenu
a été comparé à cette sauvegarde : mêmes lignes (1 conversation, 5 messages, journal vide).

**Points ouverts**

1. **Documentation d'un autre module** : `docs/FAMILY_SPACE.md` (module 6, ligne 47) cite encore des « family
   scenarios » pour le module « Et si… ». Ce fichier n'a pas été modifié, car il appartient à un autre module.

---

## 14. Choix de la langue et dictée vocale

### Demande et décisions

Demande : choisir la langue (français, anglais ou arabe) sur un écran de bienvenue avant la conversation, garder
cette langue pour toute la conversation avec la possibilité d'en changer, et dicter ses messages au micro. La voix
doit être transcrite dans la langue réellement parlée, sans traduction ni envoi automatique, avec une clé API qui
reste côté serveur. Après l'audit, l'utilisateur a validé trois choix :

| Point | Décision |
|---|---|
| Emplacement de l'écran | Le projet n'a pas d'icône flottante de chatbot : l'assistant est une page, ouverte depuis le menu « Et si… ». L'écran est donc placé en haut de cette page, demandé à chaque ouverture, avec la langue actuelle présélectionnée ; la conversation n'apparaît qu'après le choix. |
| Langue des réponses | La langue choisie, même si l'utilisateur écrit ou parle une autre langue. Elle remplace l'ancienne règle (langue du dernier message). |
| Changement de langue | Par le changement de langue commun du site (`set_lang`), avec rechargement de la page ; la conversation est rouverte par `?id=`. |

### Fonctionnement

| Élément | Détail |
|---|---|
| Écran de bienvenue | « Bienvenue ! », la question sur la langue, trois boutons (drapeau, nom de la langue). Choisir la langue actuelle ouvre la conversation tout de suite ; une autre langue passe par `set_lang` (jeton CSRF), puis revient sur l'assistant sans redemander (choix mémorisé le temps du rechargement, dans `sessionStorage`). |
| Message de bienvenue | Texte fourni par l'utilisateur, à l'identique, dans chaque langue. |
| Menu de langue | Dans l'en-tête de la conversation (globe et code de la langue), utilisable au clavier (flèches, Échap). La conversation et son historique sont gardés ; la page passe de gauche à droite ou de droite à gauche. |
| Langue des réponses | `AssistantPrompt::system()` reçoit la langue des réponses à part de celle de l'interface. Les consignes demandent de comprendre chaque message (français, anglais, arabe, dialecte tunisien en lettres arabes ou latines) et de répondre dans la langue choisie. |
| Dictée | Bouton micro : un clic pour commencer, un autre pour arrêter. États : écoute (durée, niveau, avertissement après un silence, Annuler ou Échap), conversion, puis texte placé à l'endroit du curseur. Il n'est jamais envoyé automatiquement. 60 s au plus, avec un arrêt automatique. |
| Transcription | Gemini reçoit le WAV en pièce jointe, avec des consignes : transcrire mot à mot dans la ou les langues parlées, ne jamais traduire, résumer ni répondre ; arabe et dialecte toujours en lettres arabes, même à voix basse (jamais d'« arabizi »), français et anglais en lettres latines ; dans une phrase mélangée, chaque partie reste dans sa langue ; chiffres pour les mesures ; hésitations retirées. Il renvoie un JSON imposé : `transcription` et `langue` (`fr`, `en`, `ar`, `other`, `none`). |
| Erreurs | Micro refusé, absent ou déjà utilisé, navigateur non compatible, enregistrement vide, hors connexion, format non pris en charge, trop long, limite de dictée atteinte, échec de la transcription, langue autre que les trois proposées : un message dans la langue choisie, et la saisie au clavier reste possible. |

### Choix techniques

| Choix | Raison |
|---|---|
| Enregistrement par `MediaRecorder`, puis conversion en WAV (mono, 16 kHz, 16 bits) dans le navigateur | Chaque navigateur enregistre dans son format (WebM, Ogg ou MP4) : le WAV donne un seul format, accepté par Gemini, assez léger (32 Ko par seconde) et dont le serveur lit la durée réelle avant tout appel. |
| Transcription par Gemini, appelé par le serveur | Même clé, mêmes modèles et mêmes essais que l'assistant ; clé jamais dans la page ; reconnaissance automatique de la langue parlée, même quand elle change au milieu d'une phrase. La reconnaissance vocale intégrée aux navigateurs demande au contraire une seule langue fixée à l'avance, n'existe pas dans tous les navigateurs et, selon le navigateur, envoie la voix au service de son fabricant, hors du contrôle du site. |
| Quatre notions séparées | Langue de l'interface, langue des réponses, langue parlée (reconnue à chaque dictée, sans effet sur les deux premières) et transcription (jamais traduite). |

### Fichiers

| Fichier | Changement |
|---|---|
| `assets/js/etsi-lang-gate.js` (nouveau) | Écran de bienvenue, menu de langue, choix mémorisé le temps du rechargement ; pastilles FR, EN, ع à la place des drapeaux quand le système ne les dessine pas (Windows). |
| `assets/js/etsi-voice.js` (nouveau) | Dictée : micro, états, niveau sonore, silence, durée, annulation, conversion en WAV, envoi avec le jeton CSRF, insertion du texte, erreurs. |
| `pages/front/etsi_assistant.php` | Écran de bienvenue, menu de langue, message de bienvenue, barre de dictée, bouton micro, point 4 de l'accord, scripts. |
| `assets/js/etsi-assistant.js` | Adresse de retour (`back_query`) des formulaires de langue tenue à jour avec la conversation ouverte ; pas de focus dans la zone de saisie tant que l'écran de bienvenue est affiché. |
| `assets/css/what-if.css` | Écran, menu, message de bienvenue, micro, barre de dictée, droite à gauche, téléphone, animations réduites. |
| `backend/services/AssistantPrompt.php` | Réponse dans la langue choisie ; consignes et schéma de la transcription. |
| `backend/services/GeminiClient.php` | Pièce jointe audio (`inlineData`) dans un tour de conversation. |
| `backend/services/ConversationService.php` | `transcribe()` : contrôle du WAV (`wavSeconds()`), accord, limites de la dictée, appel, journal `voix`. Accord en version 2 ; type `voix` ajouté à la table du journal. |
| `backend/controllers/AssistantController.php` | Action `transcribe`, codes HTTP (413, 422, 429), corps de la demande limité à 3,2 Mo, textes de la dictée transmis au JavaScript. |
| `config/lang/assistant_fr.php`, `assistant_en.php`, `assistant_ar.php` | Écran et message de bienvenue, menu, point 4 de l'accord, textes et erreurs de la dictée. |
| `database/schema.sql` | Type `voix` dans `etsi_ia_appel`. |
| `config/routes.php` | Commentaire de la route `etsi_api` : action `transcribe`. |
| `tests/texts_test.php`, `assistant_service_test.php`, `assistant_http_test.php`, `mock_gemini.php` | Voir le [rapport des tests, § 11](RAPPORT_TESTS.md#11-choix-de-la-langue-et-dictée-vocale). |
| `README.md`, `docs/` | Fonctionnalités, sécurité, architecture, routes, tests, dépannage. |

Aucun fichier commun hors de `What-If/` n'a été modifié pour cet ajout : l'en-tête
`Permissions-Policy: microphone=(self)` existait déjà dans `index.php`.

### Corrections après le retest

Un retest de la dictée en français, en anglais et en arabe
([rapport des tests, § 12](RAPPORT_TESTS.md#12-retest-de-la-dictée-vocale-français-anglais-arabe)) a trouvé deux
défauts de transcription du dialecte tunisien et une erreur JavaScript. L'utilisateur a validé deux corrections :

| Fichier | Correction |
|---|---|
| `backend/services/AssistantPrompt.php` | Consignes de transcription plus strictes. L'arabe et le dialecte tunisien sont toujours écrits en lettres arabes, même à voix basse : jamais en lettres latines, jamais de chiffres à la place des lettres (« arabizi »), jamais deux écritures dans un même mot. Dans une phrase qui change de langue, chaque partie reste dans la sienne : une fin en tunisien après du français reste en tunisien, sans traduction ni question ajoutée (avec un exemple). Avant : tunisien à voix faible en lettres latines 5 fois sur 5, fin tunisienne d'une phrase commencée en français traduite 3 fois sur 4. Après : lettres arabes 3 fois sur 3, fin gardée 5 fois sur 6. |
| `assets/js/etsi-voice.js` | `decode()` ne tient compte que de la première fin du décodage (les navigateurs récents la signalent deux fois, par le rappel et par la promesse). Nouvelle fonction `closeContext()`, utilisée aussi par `cleanup()` : elle ferme le contexte audio une seule fois et attrape l'erreur de `close()`. Avant, la console affichait `InvalidStateError: Cannot close a closed AudioContext` à chaque dictée, sans effet visible. |
| `tests/assistant_service_test.php` | 1 vérification ajoutée : les deux nouvelles règles sont dans la demande. L'exemple simulé de phrase mélangée écrit le tunisien en lettres arabes, comme les consignes le demandent désormais. |
| `README.md`, `docs/` | Dictée vocale, note sur les langues de la dictée, consignes envoyées à Gemini, rapport des tests (§ 12). |

### Points d'attention

1. **Accord en version 2** : un compte qui avait accepté la version 1 revoit l'accord, avec le nouveau point sur la
   voix, au prochain passage sur l'assistant.
2. **Langues de la dictée** : Google ne publie pas la liste des langues que Gemini reconnaît à l'oral. Les essais
   réels ont été faits avec des voix de synthèse. Malgré les consignes plus strictes, la fin tunisienne d'une phrase
   commencée en français a encore été traduite une fois sur six ; le texte n'étant jamais envoyé seul, l'utilisateur
   peut le corriger. La précision avec de vraies voix, et surtout en dialecte tunisien, reste à vérifier (rapport des
   tests, § 11.4 et § 12.7).
3. **Quota** : chaque dictée est une demande à Gemini, comptée dans le même quota gratuit que les réponses de
   l'assistant.
4. **Micro** : les navigateurs ne l'ouvrent que sur une page sûre (HTTPS, ou `localhost` / `127.0.0.1`).
