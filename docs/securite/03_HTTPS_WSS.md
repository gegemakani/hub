# DGTT Hub V1.2 — HTTPS et WSS

## 1. Architecture

```
                 Réseau local / Internet
                          │  seuls ports ouverts : 80 (redirection) et 443
                ┌─────────▼──────────┐
                │ gateway (Nginx)    │  TLS 1.2 / 1.3, en-têtes de sécurité
                └──┬───────┬──────┬──┘
     /             │       │      │ /app/… (WSS)
  ┌────────────────▼┐ ┌────▼────┐ ┌▼────────┐
  │ frontend :3000  │ │ nginx:80│ │ reverb  │   réseau Docker interne
  │ (Next.js)       │ │ → PHP   │ │ :8080   │   (aucun port publié)
  └─────────────────┘ └────┬────┘ └─────────┘
                           │
                      ┌────▼────┐
                      │ db      │  PostgreSQL 16, non exposé
                      └─────────┘
```

| Adresse publique | Service interne |
|---|---|
| `https://<SERVER_HOST>/` | interface web (Next.js) |
| `https://<SERVER_HOST>/api/…`, `/sanctum/…` | API Laravel |
| `wss://<SERVER_HOST>/app/…` | temps réel (Reverb) |
| `http://<SERVER_HOST>/…` | redirection 301 vers HTTPS (sauf `/.well-known/acme-challenge/`) |

Les anciens ports 3097, 8000 et 8080 ne sont plus publiés. Le service `nginx` interne, Reverb, le frontend et PostgreSQL ne sont joignables que sur le réseau Docker.

Configuration : [docker/gateway/templates/default.conf.template](../../docker/gateway/templates/default.conf.template) et le service `gateway` de [docker-compose.yml](../../docker-compose.yml).

## 2. Paramètres TLS

- Protocoles **TLS 1.2 et TLS 1.3** uniquement. TLS 1.0 et 1.1 sont refusés (vérifié avec `openssl s_client`, voir le rapport de recette).
- Suites ECDHE avec AES-GCM ou ChaCha20, toutes à confidentialité persistante.
- Tickets de session désactivés, cache de session partagé.
- Certificat serveur ECDSA P-256 (autorité interne) ou certificat Let's Encrypt.

## 3. En-têtes de sécurité

Ces en-têtes sont ajoutés par la passerelle à **toutes** les réponses : interface, API et erreurs.

| En-tête | Valeur |
|---|---|
| Strict-Transport-Security | `max-age=31536000` |
| Content-Security-Policy | `default-src 'self'` ; scripts et styles `'self' 'unsafe-inline'` ; `connect-src 'self' wss://<hôte:port>` ; `frame-src` et `object-src` : `'self' blob:` (aperçu et impression des titres générés dans le navigateur) ; `frame-ancestors 'none'` ; `base-uri 'self'` ; `form-action 'self'` |
| X-Frame-Options | `DENY` |
| X-Content-Type-Options | `nosniff` |
| Referrer-Policy | `strict-origin-when-cross-origin` |
| Permissions-Policy | caméra, micro, géolocalisation, paiement et USB désactivés |
| Cross-Origin-Opener-Policy | `same-origin` |

`Server` n'indique pas la version, et `X-Powered-By` est supprimé.

**Chemins bloqués (404)** : `/_next/image` (optimiseur d'images, surface d'attaque connue), `/storage/` (les pièces ne sont servies que par l'API authentifiée), `/apps/` (API interne de publication de Reverb), fichiers cachés (`.env`, `.git`…).

> `'unsafe-inline'` reste nécessaire pour les scripts d'amorçage de Next.js. Ce risque résiduel est documenté dans `02_VULNERABILITES.md`. L'application a été testée sous cette politique : aucune violation CSP n'a été relevée sur les écrans testés.

## 4. Certificats

### 4.1 Réseau local sans nom de domaine public (cas actuel) : autorité interne

Let's Encrypt ne peut pas certifier une adresse IP privée. Une **autorité de certification interne** est donc créée, une seule fois, sur un poste d'administration et **hors du dépôt Git** :

```bash
# 1. Autorité (RSA-4096, 10 ans) — clé ca.key à conserver hors ligne
bash scripts/tls/creer-autorite-interne.sh /chemin/securise/pki

# 2. Certificat du serveur (ECDSA P-256, 397 jours), pour l'IP et/ou le nom local
bash scripts/tls/emettre-certificat.sh /chemin/securise/pki /opt/dgtt-hub/docker/gateway/certs 192.168.10.10 dgtt-hub.local
```

Le **certificat public** de l'autorité (`ca.crt`) est ensuite installé :

- sur les postes des agents (magasin « Autorités de certification racines de confiance » de Windows, par GPO de préférence) ;
- dans l'application TV : `dgtt_hub_tv/assets/certs/dgtt-ca.pem`, avant compilation (§ 6).

#### Installation de `ca.crt` sur les postes et la borne

Avant d'installer, vérifiez que l'**empreinte SHA-256** affichée par le script est identique à celle communiquée par l'administrateur.

| Système | Commande | Navigateurs couverts |
|---|---|---|
| **Ubuntu** | `sudo bash installer-autorite-ubuntu.sh ca.crt` ([script](../../scripts/tls/installer-autorite-ubuntu.sh)) | système, Chrome, Chromium (deb et snap), Edge, Firefox (deb et snap) |
| **Windows** | dans PowerShell en administrateur : `powershell -ExecutionPolicy Bypass -File installer-autorite-windows.ps1 -Fichier .\ca.crt` ([script](../../scripts/tls/installer-autorite-windows.ps1)) | Edge, Chrome, Firefox |
| **Windows (manuel)** | double-clic sur `ca.crt` → Installer le certificat → **Ordinateur local** → « Placer tous les certificats dans le magasin suivant » → **Autorités de certification racines de confiance** | Edge, Chrome |
| **Parc Windows** | GPO : Configuration ordinateur → Paramètres Windows → Paramètres de sécurité → Stratégies de clé publique → Autorités de certification racines de confiance → Importer | tous les postes du domaine |

Pour retirer l'autorité, relancez le script avec `--retirer` (Ubuntu) ou `-Retirer` (Windows).

Fermez ensuite **complètement** le navigateur, puis rouvrez `https://<serveur>/`.

### 4.2 Nom de domaine public : Let's Encrypt

```bash
bash scripts/tls/letsencrypt.sh obtenir dgtt-hub.exemple.cg exploitation@exemple.cg
```

La validation se fait par le dossier ACME servi en HTTP sur le port 80 (volume `acme_webroot`).

### 4.3 Renouvellement automatique

Le service `deploy/systemd/dgtt-certificat.{service,timer}` s'exécute chaque jour à 03:15. Il lance [scripts/tls/renouveler-certificat.sh](../../scripts/tls/renouveler-certificat.sh), configuré dans `/etc/dgtt-hub/tls.conf` (modèle : [deploy/tls.conf.exemple](../../deploy/tls.conf.exemple)) :

- s'il reste plus de 30 jours, rien n'est fait ;
- sinon, le certificat est réémis (autorité interne) ou renouvelé (certbot), puis la passerelle est rechargée **sans coupure** (`nginx -t` puis `nginx -s reload`) ;
- en cas d'échec (clé d'autorité absente ou rechargement impossible), une alerte est envoyée par `ALERTE_CMD`.

> En mode interne, le renouvellement automatique exige que la clé de l'autorité soit présente sur le serveur (`PKI_DIR`, droits 700). **Recommandation** : laisser la clé hors ligne et renouveler à la main une fois par an. Le certificat est valable 397 jours et l'alerte se déclenche 30 jours avant l'échéance.

## 5. WebSocket (WSS)

- Le navigateur et la TV se connectent à `wss://<SERVER_HOST>/app/<REVERB_APP_KEY>` ; la passerelle relaie vers Reverb (en-têtes `Upgrade`/`Connection`).
- **Origines autorisées** : `REVERB_ALLOWED_ORIGINS` (par défaut `SERVER_HOST`). Une connexion venant d'une autre origine, ou sans origine, est refusée (`pusher:error` 4009 « Origin not allowed », vérifié).
- L'API de publication de Reverb (`/apps/…`) n'est accessible que depuis le réseau Docker.

## 6. Application Android TV

| Situation | Comportement |
|---|---|
| Configuration par défaut | `https://` et `wss://` (port 443) |
| Certificat valide (autorité publique ou interne embarquée) | connexion |
| Certificat expiré, autorité inconnue, nom ou IP non couverts | **refus** (`CERTIFICATE_VERIFY_FAILED`), sans contournement |
| HTTP / WS en clair | interdit, sauf APK compilé explicitement avec `-Pdgtt.allowCleartext=true` (réseau de test isolé) |

Confiance envers l'autorité interne :

- **côté Dart** (REST et WSS) : `CertificatsService` ajoute `assets/certs/dgtt-ca.pem` au `SecurityContext` par défaut. Les autorités du système restent reconnues ;
- **côté Android** (lecture audio native) : `network_security_config` est généré à la compilation, avec l'autorité en ancre de confiance supplémentaire.

L'application n'installe aucun rappel de contournement des erreurs de certificat. Un test automatisé vérifie que le code source n'en contient pas.

Compilation pour la production :

```bash
cp /chemin/securise/pki/ca.crt dgtt_hub_tv/assets/certs/dgtt-ca.pem   # si autorité interne
cd dgtt_hub_tv
flutter build apk --release \
  --dart-define=DGTT_API_URL=https://192.168.10.10 \
  --dart-define=DGTT_REVERB_KEY=<REVERB_APP_KEY> \
  --dart-define=DGTT_CONFIG_PIN=<code à 4 chiffres>
```

`DGTT_REVERB_KEY` est une clé **publique** d'identification de l'application, à ne pas confondre avec `REVERB_APP_SECRET`, qui ne quitte jamais le serveur.
