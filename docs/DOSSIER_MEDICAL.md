# Module Dossier médical — documentation

> Travail individuel : CRUD de 2 entités liées, Back/Front Office, validation, règles métiers.
> Architecture MVC, POO, PDO uniquement.

## 1. Installation

1. Rien à faire : les tables `dossier_medical` et `entree_medicale` sont dans `database.sql`, et elles sont aussi créées automatiquement à la première ouverture de la page (`DossierController::ensureTables`).
2. *(Facultatif, pour la démo)* exécuter `docs/dossier_demo.sql` **une seule fois** : il crée un dossier d'exemple pour le premier compte patient.
3. Ouvrir `index.php?page=dossier` (patient connecté) ou `index.php?page=admin_dossiers` (admin).

## 2. Les deux entités liées (jointure)

```
utilisateur (1) ──── (0..1) dossier_medical (1) ────< (N) entree_medicale
```

| Table | Rôle | Clé étrangère |
|---|---|---|
| `dossier_medical` | L'**Essentiel** du patient : groupe sanguin, naissance, allergies, maladies chroniques, contact d'urgence | `user_id` UNIQUE → `utilisateur.id` (CASCADE) |
| `entree_medicale` | Un événement de santé : analyse, médicament, symptôme, sommeil, alimentation, sport, visite, note | `dossier_id` → `dossier_medical.id` (CASCADE) |

Jointures utilisées :
- **Propriété d'une entrée** : `entree_medicale JOIN dossier_medical` (un patient ne touche que ses entrées).
- **Liste du backoffice** : `dossier_medical JOIN utilisateur LEFT JOIN entree_medicale` avec `COUNT`, `MAX`, `SUM(CASE…)`.
- **Patients sans dossier** : `utilisateur LEFT JOIN dossier_medical … WHERE d.id IS NULL`.

## 3. Architecture (fichiers)

| Couche | Fichiers |
|---|---|
| Modèles (attributs + getters/setters) | `models/DossierModel.php`, `models/EntreeModel.php` |
| Contrôleurs (logique, PDO) | `controllers/DossierController.php` (front + règles), `controllers/AdminDossierController.php` (back) |
| Vues front | `views/front/dossier.php`, `dossier_form.php`, `dossier_entry_form.php`, `dossier_analysis.php`, `dossier_consult.php` |
| Vues back | `views/back/pages/dossiers.php`, `dossier_view.php`, `dossier_form.php`, `entry_form.php`, `dossier_scripts.php` |
| Partials partagés | `views/partials/dossier_fields.php`, `dossier_entry_fields.php` |
| Affichage | `views/dossier_helpers.php` (pastilles, graphique SVG), `assets/css/dossier.css`, `assets/js/dossier.js` |
| Textes | `config/lang/dossier/{fr,ar,en}.php` (205 clés, préfixe `dm_`) |

## 4. CRUD

| | Frontoffice (patient) | Backoffice (admin) |
|---|---|---|
| **dossier_medical** | Créer / modifier l'essentiel (`dossier_edit`), lire (`dossier`), supprimer (`dossier_delete`) | Liste + recherche + filtres (`admin_dossiers`), voir (`admin_dossier`), ajouter / modifier (`admin_dossier_form`), supprimer (`admin_dossier_delete`) |
| **entree_medicale** | Ajouter / modifier (`dossier_entry`), lire (timeline, analyses), supprimer (`dossier_entry_delete`) | Ajouter / modifier (`admin_entry_form`), lister dans le dossier, supprimer (`admin_entry_delete`) |

## 5. Validation des formulaires

- **JavaScript** (`assets/js/dossier.js`) : règles lues dans les attributs `data-*`, messages traduits, aide à la saisie en direct.
- **PHP** (`validateDossier`, `validateEntry`) : **toujours** exécuté, source de vérité (le JS peut être contourné).
- Protection CSRF sur tous les POST, requêtes préparées PDO, sortie échappée avec `e()`.

## 6. Règles métiers

### Simples (R1–R10)

| # | Règle |
|---|---|
| R1 | Un seul dossier par patient (`UNIQUE user_id`) ; une entrée n'existe que dans un dossier |
| R2 | Le type d'entrée appartient à la liste autorisée |
| R3 | La date n'est jamais dans le futur, ni avant 1900, ni avant la naissance |
| R4 | Analyse : valeur et unité obligatoires ; plage normale = les deux bornes, minimum < maximum |
| R5 | Symptôme : intensité de 1 à 5 obligatoire |
| R6 | Sommeil : 0,5 à 24 h ; sport : 1 à 600 min |
| R7 | Médicament : date de fin ≥ date de début ; sans date de fin = traitement en cours |
| R8 | Pas de doublon (même type + nom + jour) ; un seul sommeil par jour |
| R9 | Contact d'urgence : nom **et** téléphone tunisien (8 chiffres, `+216` accepté) ensemble, ou rien |
| R10 | Un patient ne peut lire / modifier / supprimer que **ses** entrées (contrôle par jointure) |
| R11 | Une **analyse ne se saisit pas à la main** : elle vient du module de scan de bilan. On ne peut que corriger ou supprimer une analyse existante (ex. erreur de lecture) |

### Avancées (A1–A6)

| # | Règle | Valeur ajoutée |
|---|---|---|
| A1 | **Statut automatique** d'un résultat : en dessous / normal / au-dessus de sa plage | Le patient comprend son bilan sans jargon |
| A2 | **Évolution** d'une analyse : tendance (hausse / baisse / stable à ±5 %) + graphique avec zone normale | Remplace la pile de bilans papier |
| A3 | **Alertes** : résultats hors plage mis en tête de liste et en encadré | Le plus important d'abord |
| A4 | **Essentiel calculé** : traitements « en cours » déduits des dates de début/fin | Toujours à jour, sans saisie |
| A5 | **Score de complétude** du dossier + éléments manquants | Encourage un dossier utile au médecin |
| A6 | **Mode consultation** : le patient remet son écran au médecin ; lecture seule, tout le reste du compte verrouillé, sortie par mot de passe (5 essais max), déconnexion après 10 min d'inactivité, ni email ni code personnel affichés | Partage sécurisé sans compte médecin |

## 6 bis. Lien avec le module de scan de bilans (coéquipier)

- Le dossier **n'a pas de saisie manuelle d'analyse** : les boutons « Scanner un bilan » mènent au module de scan.
- Le nom de la route du module de scan est la constante `DossierController::SCAN_PAGE` (valeur par défaut : `scan_bilan`).
  Tant que cette route n'existe pas dans `config/routes.php`, les boutons sont désactivés avec un message « bientôt disponible » ;
  dès qu'elle est ajoutée, ils pointent vers elle **sans autre modification**.
- Quand le module de scan sera prêt, il suffira d'ajouter une méthode qui insère les résultats lus dans `entree_medicale`
  (`type = 'analyse'`, avec `valeur`, `unite`, `ref_min`, `ref_max`, `date_entree`) pour le dossier du patient,
  en réutilisant `DossierController::validateEntry(..., true)`. Le reste (statuts, tendances, graphiques, alertes) fonctionne déjà.

## 7. Sécurité

- PDO avec vraies requêtes préparées, paramètres nommés **uniques** (exigence des requêtes natives).
- CSRF (jeton de session existant) sur chaque POST ; rôle `admin` vérifié côté serveur pour chaque page du backoffice.
- CSP du site respectée : aucun script inline, graphique en SVG généré par PHP.
- Mode consultation appliqué **côté serveur** (`DossierController::enforceConsultationMode`, appelé par `index.php`), pas seulement en cachant des boutons.
- Le code personnel du patient n'est jamais affiché (ni consultation, ni backoffice).

## 8. Scénario de démonstration (3 minutes)

1. Connexion patient → **Mon dossier médical** → créer l'essentiel (formulaire validé en direct).
2. Les analyses viennent du **scan de bilan** (module d'un coéquipier) : en attendant, une analyse peut être saisie à la main (bouton « Ajouter une analyse »), ou chargée avec `docs/dossier_demo.sql`. Dès que la route du module de scan existe, les boutons mènent au scan.
3. Ouvrir la glycémie → **Voir l'évolution** : graphique + tendance, statut « Au-dessus de la normale » + alerte.
4. Ajouter un **symptôme** avec l'échelle de visages, puis un **médicament** sans date de fin → apparaît dans « Médicaments en cours ».
5. **A+** : agrandir le texte. Changer la langue en arabe (RTL).
6. **Mode consultation** → vue médecin en lecture seule ; essayer d'ouvrir `?page=profile` : redirigé. Quitter avec le mot de passe.
7. Connexion admin → **Dossiers médicaux** : KPI, recherche, filtre « résultats hors plage », modifier/supprimer.

## 9. Tests à faire avant le rendu

- [ ] Création d'un dossier, puis 2ᵉ tentative impossible (R1)
- [ ] Date future refusée (R3) ; fin de traitement avant début refusée (R7)
- [ ] Ajout d'une analyse à la main impossible : `?page=dossier_entry&type=analyse` ne montre pas de formulaire (R11)
- [ ] Correction d'une analyse existante possible (bouton Modifier), plage avec une seule borne refusée (R4)
- [ ] Doublon refusé (R8) ; 2 sommeils le même jour refusés
- [ ] Téléphone `98123456`, `+216 98 123 456` acceptés ; `12345` refusé (R9)
- [ ] Modifier l'`id` d'une entrée d'un autre patient dans l'URL → « n'existe pas » (R10)
- [ ] Désactiver JavaScript : le serveur refuse quand même les données invalides
- [ ] Mode consultation : `?page=profile`, `?page=dossier_entry` → retour à la consultation
- [ ] 5 mauvais mots de passe de sortie → déconnexion
- [ ] Arabe (RTL) et anglais : aucun texte manquant
- [ ] Compte non admin : `?page=admin_dossiers` refusé

## 10. Plan Git (commits significatifs)

Branche : `feature/dossier-medical`

1. `feat(db): tables dossier_medical et entree_medicale + données de démo`
2. `feat(models): DossierModel et EntreeModel`
3. `feat(dossier): contrôleur — validation et règles métiers R1-R10`
4. `feat(dossier): CRUD du dossier et des entrées (PDO)`
5. `feat(front): page Mon dossier médical, formulaires, timeline`
6. `feat(front): analyses groupées, statut automatique et graphique d'évolution (A1-A3)`
7. `feat(front): essentiel calculé, alertes, score de complétude (A4-A5)`
8. `feat(front): mode consultation en lecture seule (A6)`
9. `feat(back): liste, recherche, filtres et KPI des dossiers`
10. `feat(back): consultation, ajout, modification, suppression dossiers et entrées`
11. `feat(i18n): textes fr/ar/en du module`
12. `feat(validation): validation JavaScript des formulaires`
13. `style(a11y): taille du texte, RTL, impression`
14. `docs: documentation du module Dossier médical`

Fichiers **partagés** modifiés (à relire dans `git diff` avant de committer, ils peuvent être touchés par d'autres membres) : `index.php`, `config/routes.php`, `controllers/AuthController.php` (1 ligne), `views/front/includes/navbar.php`, `views/front/user_space.php`, `views/back/partials/sidebar.php`.

## 11. GitHub Project (cartes du Board)

| Colonne | Cartes |
|---|---|
| **Done** | Tables SQL · Modèles · Contrôleur + règles R1–R10 |
| **In progress** | CRUD front · CRUD back · Validation JS/PHP |
| **To do** | Mode consultation (A6) · Graphiques (A2) · Traductions · Tests · Documentation · Démo |

## Intégration avec les autres modules

- **Espace famille** : la carte d'urgence d'un compte reprend son groupe sanguin, ses allergies, ses maladies chroniques et son contact d'urgence quand ces cases de la carte sont vides (pas de double saisie). La famille ne la voit que si la personne partage son « Dossier médical ».
- **Rappels & visites** : en mode consultation, le médecin voit aussi les médicaments en cours (avec leurs heures) et les prochains rendez-vous saisis dans les Rappels, en lecture seule.
- **Traductions** : `config/lang/dossier/` est chargé automatiquement par `AuthController::translationsFor()`, comme les fichiers des autres modules.
- **Administration** : l'admin peut gérer les dossiers (CRUD du backoffice) ; un rappel de confidentialité est affiché. La règle commune sur l'accès de l'admin aux données de santé est à fixer par l'équipe.

## Profils à charge, transparence, scan de bilan

- **Dossier d'un profil à charge** : le gestionnaire ou un aidant d'une famille choisit « Dossier de : » en haut de la page (moi, ou un enfant / grand-parent sans compte) et tient son dossier comme le sien. Un dossier appartient à un compte (`user_id`) **ou** à un profil à charge (`membre_id`). Le mode consultation garde le dossier choisi.
- **Traitements des Rappels** : la case « Médicaments en cours » affiche aussi les médicaments suivis dans le module Rappels & visites (avec leurs heures) : pas de double saisie.
- **Journal des accès de l'administration** (`dossier_acces`) : chaque consultation ou modification d'un dossier par un admin est enregistrée et affichée au patient (« Accès de l'administration à ce dossier »). L'admin garde son CRUD, mais rien n'est invisible pour le patient.
- **Scan de bilan (Ismail)** : l'accord (route `scan_bilan`, une ligne `entree_medicale` de type `analyse` par résultat) est écrit dans `docs/family_modules_contract.sql`.
- **Espace famille** : un résultat hors norme des 7 derniers jours prévient les aidants (consentement « Analyses »).
- Backoffice : 20 dossiers par page. Mode consultation : fermeture après 30 minutes sans action.
