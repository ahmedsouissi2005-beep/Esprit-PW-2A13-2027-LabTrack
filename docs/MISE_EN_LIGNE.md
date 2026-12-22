# Mettre LabTrack en ligne (InfinityFree : gratuit, sans carte bancaire, HTTPS)

Résultat : le site accessible à `https://<nom>.infinityfreeapp.com` (ou un autre sous-domaine gratuit proposé).

> **Données de santé.** Un hébergement gratuit n'est pas fait pour des données de santé réelles.
> Utilisez des comptes et des bilans **de démonstration** uniquement.

> **Limites de l'offre gratuite.** InfinityFree bloque en général les connexions vers d'autres serveurs :
> l'import d'articles risque de ne pas fonctionner. L'envoi d'e-mails par Gmail fonctionne (étape « Activer les e-mails »). Le reste du site (comptes, rappels, dossier médical, famille, infos) fonctionne.

---

## 0. Préparer les fichiers (sur le PC)

Le dossier `deploy/` du projet (jamais publié dans Git) contient :

* `deploy/htdocs/` : **exactement** ce qu'il faut envoyer (sans documentation, tests, `.git`, ni vos clés locales) ;
* `deploy/labtrack_base.sql` : la base à importer, déjà adaptée (pas de `CREATE DATABASE`, **pas de compte admin connu de tous**).

Pour le régénérer après des modifications du code (Git Bash, à la racine du projet, après un commit) :

```bash
rm -rf deploy && mkdir -p deploy/htdocs && git archive HEAD | tar -x -C deploy/htdocs
cd deploy/htdocs && rm -rf docs tests README.md LICENSE database.sql .gitignore .gitattributes && mkdir -p storage/bilans storage/mails && cd ../..
sed -e '/^CREATE DATABASE/,/;/d' -e '/^USE /d' -e '/^INSERT IGNORE INTO utilisateur/,/;/d' -e '/admin@labtrack\.tn/d' database.sql > deploy/labtrack_base.sql
```

(puis recréer `deploy/htdocs/config/database.local.php`, étape 3.)

## 1. Créer le compte et le site

1. Sur <https://www.infinityfree.com> : **Sign Up** (e-mail et mot de passe seulement).
2. **Create Account** : choisir un sous-domaine gratuit (exemple `labtrack-demo.infinityfreeapp.com`).
3. Notez le **mot de passe du compte d'hébergement** (onglet *Account Details*, bouton *Show*) : il sert pour FTP et MySQL.

## 2. Créer la base de données

1. Panneau du compte > **MySQL Databases** > créer une base nommée `labtrack`.
2. Notez : **MySQL Hostname** (`sqlXXX.infinityfree.com`), **DB Name** (`if0_XXXXXXXX_labtrack`), **Username** (`if0_XXXXXXXX`).
3. Bouton **phpMyAdmin** à côté de la base > onglet **Importer** > fichier `deploy/labtrack_base.sql` > **Exécuter**.

## 3. Renseigner la connexion MySQL

Ouvrez `deploy/htdocs/config/database.local.php` et remplacez les `XXX` par les valeurs de l'étape 2
(le mot de passe est celui du compte d'hébergement).

## 4. Envoyer les fichiers

Sans aucun logiciel à installer : le script `docs/envoyer_ftp.ps1` utilise `curl`, déjà présent dans Windows.
Dans PowerShell, à la racine du projet :

```powershell
powershell -ExecutionPolicy Bypass -File docs\envoyer_ftp.ps1 -Utilisateur if0_XXXXXXXX
```

* Le mot de passe demandé est celui du compte d'hébergement (il ne s'affiche pas pendant la frappe).
* Tous les fichiers de `deploy/htdocs/` partent dans `htdocs` sur le serveur, y compris les `.htaccess` qui protègent le site.
* Le script refuse de partir tant que `config/database.local.php` contient encore des `XXX`.
* Pour voir ce qui serait envoyé sans rien envoyer : ajouter `-Essai`.

Le fichier d'accueil d'InfinityFree (`index2.html`) peut rester : `index.php` passe avant lui.

### Activer l'IA (Gemini) en ligne

`deploy/htdocs/` ne contient pas vos clés : sans elles, les fonctions IA ne répondent pas en ligne.
InfinityFree autorise bien les appels vers l'API Gemini (vérifié le 15/12/2026).

1. Copier `config/ai.local.php` (et `config/etsi.env` si vous l'utilisez) dans `deploy/htdocs/config/`
   — de préférence avec une clé créée **pour le site en ligne**, distincte de celle du PC.
2. Envoyer seulement ces fichiers :

   ```powershell
   powershell -ExecutionPolicy Bypass -File docs\envoyer_ftp.ps1 -Utilisateur if0_XXXXXXXX -Fichiers config\ai.local.php,config\etsi.env
   ```

Ils restent protégés en ligne (`/config/` renvoie 403).

### Activer les e-mails (code « mot de passe oublié »)

Sans `config/mail.local.php` sur le serveur, aucun e-mail ne part et le site affiche une erreur d'envoi.

1. Compte Google > Sécurité : activer la validation en 2 étapes, puis créer un **mot de passe d'application**.
2. Copier `config/mail.example.php` en `deploy/htdocs/config/mail.local.php` et remplir `username` et `password`.
3. Envoyer ce fichier :

   ```powershell
   powershell -ExecutionPolicy Bypass -File docs\envoyer_ftp.ps1 -Utilisateur if0_XXXXXXXX -Fichiers config\mail.local.php
   ```

4. Demander un code sur le site avec un compte existant. Les ports 587 et 465 sont essayés automatiquement.
   En cas d'échec, la cause est à la dernière ligne de `htdocs/storage/mails/journal.log` (gestionnaire de fichiers).

Si le FTP ne répond pas (`server response timeout`), envoyer les fichiers avec le **File Manager** d'InfinityFree.

## 5. Activer le HTTPS

Panneau InfinityFree > **SSL/TLS** (ou *Free SSL Certificates*) : demander le certificat pour votre sous-domaine
et attendre qu'il soit **actif** (quelques minutes à quelques heures).
Le site redirige ensuite tout seul de `http://` vers `https://` (règle du `.htaccess`).

## 6. Créer le compte administrateur

Aucun compte admin n'est créé par la base, volontairement (celui des tests a un mot de passe public).

1. Sur le site en ligne, **S'inscrire** avec votre e-mail et un mot de passe solide.
2. Dans phpMyAdmin, onglet **SQL** :

   ```sql
   UPDATE utilisateur SET role = 'admin' WHERE email = 'votre.adresse@exemple.com';
   ```

3. Se déconnecter puis se reconnecter : le back office est disponible.

## 7. Vérifier

* `http://...` redirige vers `https://...`
* ces adresses renvoient **403 ou 404** : `/config/database.local.php`, `/controllers/AuthController.php`,
  `/storage/bilans/`, `/database/`, `/.htaccess`
* la connexion avec `admin@labtrack.tn` / `Admin@1234` est refusée (le compte n'existe pas).

En cas de page blanche ou d'erreur 500 : panneau InfinityFree > **Alter PHP Config** > *Display errors* activé
le temps de lire l'erreur, **puis désactivé**.

---

## Ce qui protège le site en ligne

| Protection | Où |
|---|---|
| HTTPS forcé, HSTS, cookie de session `Secure` | `.htaccess`, `index.php` |
| Seuls `index.php` et `assets/` sont accessibles ; code, configuration, SQL et dossiers `storage/` refusés | `.htaccess` à la racine et dans chaque dossier |
| Erreurs PHP jamais affichées dans la page | réglage par défaut d'InfinityFree (*Alter PHP Config*), `config/database.php` |
| En-têtes CSP, anti-clickjacking, nosniff, session 30 min, CSRF, requêtes préparées | déjà dans le code (voir `docs/SECURITE.md`) |
| Aucun compte admin au mot de passe connu ; mots de passe et clés jamais dans Git | `deploy/labtrack_base.sql`, `config/*.local.php` |
