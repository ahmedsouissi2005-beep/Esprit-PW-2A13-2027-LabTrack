# Mettre LabTrack derrière Cloudflare (protections anti-robots)

Le code de LabTrack se protège déjà seul (voir `docs/SECURITE.md`) :
`robots.txt`, refus des robots d'IA déclarés, limitation de débit par adresse IP, pages privées en `noindex`, email de contact protégé.

Cloudflare ajoute une protection **avant** le serveur : les robots sont arrêtés sur son réseau, sans consommer Apache ni MySQL.
Ces réglages se font dans le tableau de bord Cloudflare : ils ne s'appliquent qu'au site **en ligne**, jamais à `localhost`.

> Les noms de menus ci-dessous peuvent bouger un peu d'une version du tableau de bord à l'autre.

## 0. Prérequis

1. Un nom de domaine pour le site (ex. `labtrack.tn`) et un compte Cloudflare (offre **Free** suffisante).
2. Ajouter le domaine dans Cloudflare, puis remplacer les serveurs DNS chez le registraire par ceux que Cloudflare indique.
3. Dans **DNS**, l'enregistrement du site doit avoir le **nuage orange** (« Proxied ») : sinon le trafic ne passe pas par Cloudflare et rien ci-dessous ne s'applique.
4. **SSL/TLS** : mode **Full (strict)** si le serveur a un certificat valide.
5. Dans `config/security.php`, mettre `'trust_cloudflare' => true`.
   Derrière Cloudflare, toutes les requêtes arrivent depuis ses adresses : sans ce réglage, tous les visiteurs partageraient la même limite.
   LabTrack lit alors l'en-tête `CF-Connecting-IP`, **seulement** si la requête vient d'une adresse de Cloudflare (liste dans `config/BotGuard.php`).

## 1. Bot Fight Mode

Met au défi (challenge JavaScript) les robots reconnus par Cloudflare, sur tout le site.

- **Security → Bots → Bot Fight Mode : On.**
- Limites de l'offre gratuite : il s'applique à tout le domaine et ne se règle pas page par page.
- À vérifier après activation : connexion, assistant « Et si… » (appels `etsi_api`), notifications de la famille (`family_unread`) et la carte d'urgence ouverte par QR code sur un téléphone.
  Ces appels viennent d'un vrai navigateur : ils passent normalement.

## 2. AI Crawl Control

Montre quels robots d'IA visitent le site et permet de les bloquer un par un.

- **AI Crawl Control** (ou **Security → Bots → Block AI bots**) : bloquer les robots d'IA sur **tout le domaine**.
- Option « robots.txt géré par Cloudflare » : on peut la laisser désactivée, LabTrack fournit déjà son `robots.txt`.
- Différence avec LabTrack : `BotGuard::blockAiBots()` ne reconnaît un robot qu'à son nom (user-agent), qu'un robot peut cacher ;
  Cloudflare le reconnaît aussi à son comportement et à ses adresses.

## 3. Limitation de débit (Rate limiting rules)

Doublon de la limite de LabTrack, mais appliqué avant le serveur.

- **Security → WAF → Rate limiting rules → Create rule** (une règle avec l'offre gratuite). Exemple :
  - *If incoming requests match* : `URI Query String` **contains** `page=login` **and** `Request Method` **equals** `POST`
  - *Same characteristics* : IP
  - *When rate exceeds* : 10 requêtes par 10 secondes (période imposée par l'offre gratuite)
  - *Then* : **Block** (ou **Managed Challenge**) pendant 10 secondes
- Les limites plus fines (inscription, mot de passe oublié, IA, carte d'urgence) restent gérées par `config/security.php`.

## 4. Obfuscation des emails (Scrape Shield)

- **Scrape Shield → Email Address Obfuscation : On.**
- LabTrack protège déjà son email de contact (`obfuscatedEmail()` dans `views/helpers.php`) ; Cloudflare protège en plus toute adresse qui serait écrite ailleurs dans les pages.

## 5. Captcha (Turnstile)

Le captcha des pages de connexion et d'inscription utilise aussi Cloudflare (Turnstile).
Créer le widget dans **Turnstile → Add widget** pour le domaine du site, puis mettre les clés dans `config/captcha.local.php` (voir `config/captcha.example.php`).

## 6. Vérifier

```bash
# robots.txt servi
curl -s https://labtrack.tn/robots.txt | head

# Un robot d'IA déclaré est refusé (403)
curl -s -o /dev/null -w "%{http_code}\n" -A "GPTBot/1.0" https://labtrack.tn/index.php

# Pages privées non indexables
curl -sI "https://labtrack.tn/index.php?page=dashboard" | grep -i x-robots-tag
```

Dans le tableau de bord : **Security → Events** liste les requêtes bloquées ou mises au défi.
