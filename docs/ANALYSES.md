# Module Analyses sanguines (Ismail)

Le patient colle le compte rendu de son laboratoire ; LabTrack le lit, explique chaque résultat avec des
mots simples (français, anglais, arabe), prépare les questions à poser au médecin et suit l'évolution.

## Parcours

| Page (`?page=`) | Ce qu'elle fait |
|---|---|
| `analyses` | Dernière valeur de chaque analyse (statut, mini-courbe, évolution), liste des bilans (recherche, filtre « hors norme », pages), comparaison |
| `scan_bilan` | **Lire un bilan** : coller le texte du PDF du laboratoire → tableau pré-rempli à vérifier. `&manual=1` : saisie à la main |
| `analyse_save` | POST : enregistre le bilan vérifié (nouveau, ou `id` pour une modification), avec photo / PDF facultatif |
| `analyse_bilan` | Un bilan expliqué : résumé, jauge par résultat, explication, **questions au médecin**, impression |
| `analyse_edit` / `analyse_delete` | Modifier / supprimer (POST) |
| `analyse_compare` | Deux bilans côte à côte : hausse / baisse, %, « se rapproche » ou « s'éloigne » de la normale |
| `analyse_file` | Le fichier joint, envoyé par PHP après contrôle du titulaire |
| `admin_analyses` | Backoffice : chiffres seulement (aucun nom, aucun résultat individuel) |

Le sélecteur **« Bilans de : »** permet de tenir les bilans d'un profil à charge de l'Espace famille
(même règle que les Rappels et le Dossier : gestionnaire ou aidant de la famille).

## Le lecteur de bilan (`controllers/BilanParser.php`)

Classe sans base de données. Pour chaque ligne du texte :

1. cherche un nom du catalogue `config/analytes.php` (19 analyses courantes, plusieurs noms chacune :
   « Créatininémie », « Kaliémie », « TGP »…), du plus long au plus court ;
2. lit la valeur juste après (virgule ou point, milliers séparés : `250 000`), l'unité (`g/L`, `/mm3`…)
   et la plage imprimée (`0,70 - 1,10`, `< 5`, `> 0,40`) ;
3. sans plage imprimée, reprend celle du catalogue **si l'unité est la même** ; sinon la ligne est
   marquée « unité différente : recopiez la plage » ;
4. accepte aussi les analyses hors catalogue écrites `Nom valeur unité min - max` ;
5. trouve la date du prélèvement et le laboratoire ; liste les lignes avec un nombre non comprises.

Rien n'est enregistré avant la vérification par le patient.

## Assistant IA (Google Gemini, offre gratuite) – facultatif

Deux fonctions, avec l'API Gemini de Google appelée par l'extension curl de PHP (`controllers/AiAssistant.php`,
modèle `gemini-3-flash-preview` par défaut, lecture des photos en « réflexion légère » pour répondre en quelques secondes). **Gratuit et rien à installer** : pas de Composer, pas de bibliothèque.

| Où | Ce que fait l'IA |
|---|---|
| **Lire un bilan** → carte « Photo ou PDF du bilan » | lit la photo ou le PDF du laboratoire et remplit le même tableau à vérifier (sortie JSON imposée par un schéma, puis revérifiée comme une saisie : nombres, plages, codes du catalogue, doublons). Le fichier lu est joint au bilan. |
| **Page d'un bilan** → carte « Assistant IA » | « Expliquer mon bilan simplement » et questions libres sur ce bilan, dans la langue du site (français, anglais, arabe), avec l'évolution depuis le bilan précédent. Les réponses sont gardées avec le bilan (pas de deuxième appel, le quota gratuit est économisé) et supprimées si ses résultats changent. |

Garde-fous :

- **accord explicite** du patient (case à cocher) à chaque envoi ; seuls le fichier ou les résultats chiffrés
  partent, jamais le nom, l'email ou le code du compte ;
- consignes de l'IA : pas de diagnostic, pas de médicament ni de dose, appel au médecin / au 190 si une
  valeur paraît dangereuse, rappel final que seul le médecin interprète ; le contenu du bilan et la question
  sont traités comme des données (protection contre les instructions cachées) ;
- réponse bloquée par les filtres de Google ou coupée : message clair ; erreurs (clé ou modèle refusé, quota
  gratuit atteint, service occupé, réseau) traduites pour le patient ; un seul nouvel essai si Google est surchargé ;
- **offre gratuite** : Google peut conserver et relire ce qui est envoyé pour améliorer ses produits. La case
  d'accord le dit au patient ; pour la démonstration, utiliser des bilans d'exemple ;
- **20 appels par compte et par jour** (`ia_appel`), un seul envoi à la fois (bouton bloqué pendant l'attente) ;
- réponses affichées échappées (aucun HTML exécuté) ; le backoffice ne montre que des nombres.

### Activer l'IA

1. créer une clé gratuite sur **aistudio.google.com** → « Get API key » (compte Google, sans carte bancaire) ;
2. copier `config/ai.example.php` en `config/ai.local.php` (ignoré par Git) et y coller la clé.

Sans clé, les cartes IA n'apparaissent pas et le module fonctionne comme avant. Si Google répond que le
modèle n'existe plus, mettre dans `model` le nom d'un modèle « Flash » actuel affiché dans AI Studio.
Optionnel : activer `extension=gd` dans `php.ini` pour que les photos soient réduites et nettoyées
(métadonnées) avant l'envoi.

## Tables

`bilan_sanguin` (1) ──< `bilan_resultat` (N), dans `database.sql` et créées au premier usage.
Assistant IA : `bilan_ia` (réponses gardées avec le bilan) et `ia_appel` (journal des appels, limite quotidienne).
Une base qui a la version courte de `bilan_sanguin` (fichier de contrat) reçoit les colonnes manquantes.

## Règles métiers

- R1 titre et date obligatoires, date jamais dans le futur
- R2 1 à 40 résultats, chacun avec nom, valeur numérique et unité
- R3 plage normale facultative, min < max
- R4 une analyse une seule fois par bilan
- R5 fichier : PDF / JPEG / PNG / WebP, 5 Mo, type lu dans le fichier (`finfo`, `%PDF-`, `getimagesize`),
  nom aléatoire, `storage/bilans` fermé au web, images redessinées (métadonnées effacées)
- R6 on ne voit et ne modifie que ses bilans et ceux des profils qu'on gère (contrôle à chaque page)
- statut bas / normal / élevé ; `hors_norme` = au moins un résultat anormal

## Liens avec les autres modules

- **Dossier médical (Fatma)** : chaque résultat est copié dans `entree_medicale` (type `analyse`) avec
  `[Bilan #id]` en tête des notes → courbes, tendance et mode consultation du dossier. Copies remplacées
  à la modification, supprimées avec le bilan. La route `scan_bilan` existant, les boutons « ajouter une
  analyse » du dossier mènent ici (accord dans `docs/family_modules_contract.sql`).
- **Espace famille (Ahmed)** : un bilan hors norme des 7 derniers jours prévient le gestionnaire et les
  aidants (consentement « Analyses ») ; les copies du dossier ne déclenchent pas une deuxième alerte.

## Tester vite

1. Connecté en patient : menu **Analyses** → **Lire un bilan** → **Essayer avec un exemple** → **Lire le bilan**.
2. Vérifier le tableau, **Enregistrer le bilan** : page expliquée, questions au médecin.
3. Saisir un deuxième bilan plus ancien (**Saisir à la main**) puis **Comparer**.
