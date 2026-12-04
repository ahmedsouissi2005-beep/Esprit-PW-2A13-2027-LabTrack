# Module « Infos et alertes santé » (fonction 3, Fadi)

Slide du projet : *Articles fiables (OMS, ministère de la Santé), Favoris pour garder les articles utiles, Alertes : nouvel article, campagne, dépistage.*

## Installation (2 minutes)

1. Rien d'obligatoire : les tables (`article`, `favori`, `alerte`, `alerte_lue`, `article_ia`) sont dans `database.sql` et créées aussi à la première visite. Pour la démo : phpMyAdmin → onglet SQL → `docs/infos_demo.sql` (9 articles + 5 alertes). Les articles des sites officiels arrivent ensuite chaque semaine (`config/import.php`).
2. Se connecter en patient → menu **Infos santé**. Se connecter en admin (`admin@labtrack.tn`) → sidebar **Articles de santé** et **Alertes santé**.

## Ce que fait le module

| Côté | Fonction |
|---|---|
| Patient | Liste d'articles avec recherche (titre / résumé), filtres catégorie et source, pagination (9 par page), langue de l'interface par défaut + lien « toutes les langues » |
| Patient | Détail d'un article avec **lien vers la source officielle**, bouton favori, articles proches |
| Patient | **Favoris** : ajouter / retirer (POST + CSRF), page « Favoris » |
| Patient | **Alertes** (nouvel article, campagne, dépistage) : bandeau des non lues, compteur, « marquer comme lue », « tout marquer » |
| Admin | **CRUD articles** : recherche, filtres, brouillon / publié, aperçu, suppression avec confirmation |
| Admin | **CRUD alertes** : type, langue, période d'affichage (début / fin), article lié, active / inactive |
| Admin | Case « Prévenir les patients » : publier un article crée automatiquement l'alerte « Nouvel article » dans sa langue |
| Patient | **« Pour vous »** (vue par défaut) : articles sur SES sujets de santé, d'après les maladies chroniques de son dossier médical et ses analyses hors norme des 12 derniers mois (dossier et bilans sanguins). Calculé sur le serveur, rien n'est envoyé ailleurs |
| Patient | Un gestionnaire ou aidant d'une famille choisit « Articles pour : Moi / Mamie… » : la vue utilise alors le dossier du proche (même règle `ownersFor()` que le dossier médical et les rappels) |
| Patient | **IA « Expliquer simplement »** (Google Gemini, gratuit) : l'article est résumé avec des mots simples dans la langue du patient, avec les points à retenir. Seul le texte public de l'article est envoyé ; l'explication est gardée dans `article_ia` (une par article et par langue, partagée), effacée quand l'admin modifie l'article |
| Admin | Liste des alertes avec la colonne **Public** (tous, familles avec enfants, familles avec aînés) |
| Admin | **Import hebdomadaire** des flux officiels (OMS, ministère…) : les articles importés sont des brouillons à relire, avec leur **vraie date de publication** (RSS `pubDate`, Atom `published`/`updated`) |

## Modèle de données (clés étrangères vers `utilisateur`)

```
utilisateur 1──N favori N──1 article        (clé primaire composée user_id + article_id : pas de doublon)
utilisateur 1──N alerte_lue N──1 alerte
article 1──N alerte (article_id, ON DELETE SET NULL)
article.auteur_id -> utilisateur (ON DELETE SET NULL)
article 1──N article_ia (une explication IA par langue, ON DELETE CASCADE)
```

## Fichiers

**Nouveaux** : `database_infos.sql`, `models/ArticleModel.php`, `models/AlerteModel.php`, `controllers/InfoController.php`, `controllers/AdminInfoController.php`, `config/lang/infos_{fr,ar,en}.php`, `views/front/infos.php`, `info_article.php`, `info_favorites.php`, `info_alerts.php`, `views/front/includes/info_tabs.php`, `info_card.php`, `views/back/pages/articles.php`, `article_form.php`, `alerts.php`, `alert_form.php`, `infos_scripts.php`, `assets/front/css/infos.css`, `assets/back/js/infos.js`.

**Modifiés (petits changements dans les fichiers des autres membres, à relire en Pull Request)** :

| Fichier | Propriétaire | Changement |
|---|---|---|
| `config/routes.php` | Ahmed | 12 routes ajoutées |
| `index.php` | Ahmed | 2 `require_once` (mes contrôleurs) |
| `controllers/AuthController.php` | Ahmed | `loadTranslations()` fusionne `infos_xx.php` ; liste blanche de `changeLang()` : 5 pages |
| `views/front/includes/navbar.php` | commun | lien « Infos santé » (connecté) |
| `views/front/user_space.php` | Fadi | la carte « Infos et alertes santé » devient un lien |
| `views/back/partials/sidebar.php` | Fatma | deux liens à la place de « Bientôt » |

## Sécurité (à expliquer à la démo)

| Risque | Protection |
|---|---|
| Injection SQL | Requêtes préparées PDO ; `LIKE` avec `%` et `_` échappés ; `LIMIT` lié en entier ; un paramètre nommé n'est jamais réutilisé (`:q1`, `:q2`) |
| XSS | `e()` sur toutes les sorties ; contenu des articles en texte brut (échappé puis découpé en paragraphes) ; aucun script inline (CSP) |
| CSRF | Jeton vérifié (`hash_equals`) sur tous les POST : favori, alerte lue, CRUD admin |
| Accès | `requireAuth()` sur les pages patient ; `requireRole('admin')` dans le constructeur d'`AdminInfoController` ; un brouillon n'est visible que par un admin |
| Lien malveillant | Lien source validé (`http` ou `https` seulement, refus de `javascript:`), re-vérifié à l'affichage, `rel="noopener noreferrer"` |
| Fiabilité | Source + lien obligatoires ; OMS ⇒ domaine `who.int`, ministère ⇒ domaines officiels seulement (`santetunisie.rns.tn`, `sante.gov.tn`, `*.gov.tn`) |
| IA | Case d'accord obligatoire, limite commune de 20 demandes par jour (`AiUsage`), seul le texte public de l'article est envoyé, réponse échappée et coupée, brouillons refusés |
| Redirection libre | Liste blanche des pages de retour après un favori |
| Paramètres piégés | `?q[]=x` ou champs tableau sont traités comme du texte vide |

## Scénarios de test

1. Patient : `?page=infos` → 5 articles FR. Cliquer « Afficher toutes les langues » → 9 articles.
2. Rechercher `tension` → 1 article. Filtrer Catégorie = Diabète + Source = OMS.
3. Ouvrir un article → bouton « Voir la source officielle » ouvre who.int dans un nouvel onglet.
4. Étoile : ajouter, onglet Favoris (compteur +1), retirer. Rafraîchir la page : pas de double ajout.
5. Alertes : bandeau sur la liste, badge rouge sur l'onglet ; « Marquer comme lue » → le compteur baisse ; « Tout marquer » → 0.
6. Admin : ajouter un article avec lien `javascript:alert(1)` → refusé. Source OMS avec lien `https://example.com` → « le lien doit pointer vers who.int ». Source ministère avec `https://x.org` → refusé.
7. Admin : créer un article publié avec « Prévenir les patients » → une alerte « Nouvel article : … » apparaît côté patient. Le mettre en brouillon → patient sur `?page=info_article&id=N` : « Cet article n'est pas disponible ».
8. Admin : alerte avec date de fin hier → invisible côté patient. Fin avant début → erreur.
9. Supprimer un article mis en favori : le favori disparaît (CASCADE), l'alerte liée reste sans lien (SET NULL).
10. Patient sur `?page=admin_articles` → erreur 403. Déconnecté sur `?page=infos` → page de connexion.
11. POST du favori sans jeton CSRF (F12, supprimer le champ) → « Jeton de sécurité invalide ».
12. Passer en arabe : pages en RTL, articles AR, textes traduits. Idem en anglais.

## Limites connues

- Le contenu de démonstration est un résumé généraliste : **à faire relire par un médecin** avant la soutenance. Les liens pointent vers les pages de l'OMS et le portail du ministère ; vérifier qu'ils s'ouvrent encore.
- Pas d'e-mail ni de notification push : les alertes sont visibles dans l'application.
- Une alerte « nouvel article » est créée à l'enregistrement, elle n'est pas mise à jour si l'article est renommé ensuite.
