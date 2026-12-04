LABTRACK — FUSION DES DEUX DOSSIERS

Projet de base : LabTrack_Rappels_Visites_Controles_MAJ
Fonctionnalités intégrées : rappels-ia

La fusion a conservé les fichiers propres au premier projet et a intégré les fichiers
du deuxième dossier. Les fichiers communs ont été remplacés par leurs versions du
deuxième dossier, notamment les routes, index.php, RappelController.php, les vues
Rappels et database.sql.

À FAIRE AVANT LE TEST :
1. Extraire ce dossier dans C:\\xampp8\\htdocs\\ (par exemple LabTrack_Fusionne).
2. Vérifier config/database.php et démarrer Apache + MySQL dans XAMPP.
3. Importer/mettre à jour database.sql dans phpMyAdmin si nécessaire (faire une sauvegarde
   de la base existante avant toute mise à jour).
4. Pour activer l'IA, ouvrir config/ai.local.php et placer une clé Gemini valide
   dans api_key. Activer aussi l'extension curl dans le php.ini de XAMPP, puis
   redémarrer Apache. Sans clé/cURL, une carte explique comment activer l'IA.
5. Ouvrir http://localhost/LabTrack_Fusionne/ et tester d'abord la connexion, puis
   les rappels, rendez-vous, Back Office et fonctions IA.

IMPORTANT :
- config/ai.local.php est un fichier local ignoré par Git ; ne jamais publier la clé.
- Une clé API Gemini valide et l'extension PHP cURL sont nécessaires pour utiliser l'IA.
- Vérifier les modules référencés par les routes avant une validation complète :
  le paquet source peut dépendre de fichiers d'autres modules non fournis dans les
  deux archives (par exemple AnalyseController.php).

Un modèle de configuration est fourni dans config/ai.example.php ; copier vers config/ai.local.php et ajouter la clé Gemini.
