# Mettre LabTrack en ligne (alwaysdata, gratuit, HTTPS)

Résultat : le site accessible à `https://<compte>.alwaysdata.net`, en HTTPS, avec la base MySQL de l'hébergeur.
Remplacez partout `<compte>` par le nom de compte choisi à l'étape 1 (exemple : `labtrack`).

> **Données de santé.** Une offre gratuite n'est pas un hébergement certifié pour des données de santé réelles.
> Utilisez des comptes et des bilans **de démonstration** uniquement.

---

## 1. Créer le compte

1. Sur <https://www.alwaysdata.com>, **Inscription**, puis l'offre **Gratuit (100 Mo)**.
2. Le **nom du compte** devient l'adresse du site : `<compte>.alwaysdata.net`.

## 2. Régler PHP et HTTPS (panneau d'administration)

1. **Environnement > PHP** : choisir **PHP 8.2** ou plus récent.
2. **Web > Sites** : modifier le site existant
   * Type : **PHP**, répertoire racine : `/www/`
   * Onglet **SSL** : cocher **Forcer le HTTPS**.
   Le certificat de `<compte>.alwaysdata.net` est fourni automatiquement.

## 3. Créer la base de données

1. **Bases de données > MySQL > Ajouter une base** : nom `<compte>_labtrack`.
2. **Utilisateurs > Ajouter** : un utilisateur avec un **mot de passe long et unique** (générateur), droits sur `<compte>_labtrack`.
3. Notez l'hôte affiché : `mysql-<compte>.alwaysdata.net`.

## 4. Envoyer le code (SSH + Git)

1. **Accès distant > SSH** : activer la connexion par mot de passe pour l'utilisateur SSH.
2. Depuis PowerShell :

   ```powershell
   ssh <compte>@ssh-<compte>.alwaysdata.net
   ```

3. Sur le serveur :

   ```bash
   rm -rf ~/www && git clone https://github.com/ahmedsouissi2005-beep/Esprit-PW-2A13-2027-LabTrack.git ~/www
   cd ~/www
   ```

   Pour une autre branche que `main` : `git checkout <branche>`.
   Mises à jour plus tard : `cd ~/www && git pull`.

   *Sans SSH :* FileZilla en SFTP sur `ssh-<compte>.alwaysdata.net`, envoyer le projet dans `www/`
   **sans** `docs/`, `tests/`, `.git/` ni les fichiers `config/*.local.php` et `config/etsi.env` de votre PC.

## 5. Configuration du serveur (jamais dans Git)

Toujours dans `~/www` :

```bash
cat > config/database.local.php <<'EOF'
<?php
return [
    'host'     => 'mysql-<compte>.alwaysdata.net',
    'dbname'   => '<compte>_labtrack',
    'user'     => '<utilisateur MySQL>',
    'password' => '<mot de passe MySQL>',
];
EOF
chmod 600 config/database.local.php
```

Facultatif, selon les modules à activer (copier l'exemple puis le remplir avec `nano`) :

| Fichier à créer | Modèle | Sert à |
|---|---|---|
| `config/etsi.env` | `config/etsi.env.example` | Clé Gemini du module « Et si… » |
| `config/ai.local.php` | `config/ai.example.php` | Assistant IA des analyses |
| `config/mail.local.php` | `config/mail.example.php` | Vrais e-mails (mot de passe oublié, rappels) |

Utilisez des **clés différentes** de celles de votre PC, et `chmod 600` sur chaque fichier.

## 6. Importer la base

`database.sql` crée une base `labtrack`, ce qui est interdit chez l'hébergeur : on retire ces lignes à l'import.

```bash
sed -e '/^CREATE DATABASE/,/;/d' -e '/^USE /d' database.sql \
  | mysql -h mysql-<compte>.alwaysdata.net -u <utilisateur MySQL> -p <compte>_labtrack
```

Les tables des autres modules sont créées par le site lui-même au premier passage.

## 7. Changer le compte administrateur (obligatoire)

Le compte de test `admin@labtrack.tn` / `Admin@1234` est écrit dans le README public : n'importe qui pourrait s'y connecter.
Avant de partager l'adresse :

```bash
php -r 'echo password_hash(readline("Nouveau mot de passe : "), PASSWORD_DEFAULT), PHP_EOL;'
```

Copiez le résultat (`$2y$...`), puis :

```bash
mysql -h mysql-<compte>.alwaysdata.net -u <utilisateur MySQL> -p <compte>_labtrack \
  -e "UPDATE utilisateur SET email='<votre e-mail admin>', password='<le \$2y\$... copié>' WHERE email='admin@labtrack.tn';"
```

(Dans la commande, écrivez `\$` devant chaque `$` du hachage.)

## 8. Vérifier

Ouvrez `https://<compte>.alwaysdata.net` puis contrôlez :

* `http://...` redirige vers `https://...`
* ces adresses renvoient **403 ou 404** : `/database.sql`, `/README.md`, `/.git/config`, `/config/database.local.php`, `/storage/bilans/`, `/controllers/AuthController.php`
* connexion avec le **nouveau** mot de passe admin ; l'ancien `Admin@1234` est refusé.

## 9. Import automatique des articles (facultatif)

**Avancé > Tâches planifiées** : commande `php ~/www/import_articles.php`, une fois par jour.

---

## Ce qui protège le site en ligne

| Protection | Où |
|---|---|
| HTTPS forcé, HSTS, cookie de session `Secure` | `.htaccess`, `index.php` |
| Seuls `index.php` et `assets/` sont accessibles ; code, configuration, `.git`, SQL, documentation et dossiers `storage/` refusés | `.htaccess` à la racine et dans chaque dossier |
| Erreurs PHP jamais affichées (journal du serveur seulement) | `.user.ini`, `config/database.php` |
| En-têtes CSP, anti-clickjacking, nosniff, session 30 min, CSRF, requêtes préparées | déjà dans le code (voir `docs/SECURITE.md`) |
| Mots de passe et clés hors de Git, lisibles par le seul compte | fichiers `config/*.local.php`, `chmod 600` |

En cas d'erreur 500 juste après l'envoi : **Journaux** dans le panneau alwaysdata (`~/admin/logs`).
