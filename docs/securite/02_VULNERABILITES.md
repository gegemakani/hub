# DGTT Hub V1.2 — Vulnérabilités corrigées et résiduelles

Mesures du 26/11/2026 sur la branche `security-kiosk-v1.2`.

## 1. Synthèse avant / après

| Périmètre | Avant (V1.1) | Après (V1.2) | Outil |
|---|---|---|---|
| Dépendances web (npm) | 27 paquets : 2 critiques, 16 élevées, 9 moyennes | **0** (production et développement) | `npm audit` |
| Dépendances PHP (Composer) | 55 avis / 15 paquets : 1 critique, 20 élevés | **0** | `composer audit` |
| Application TV (Flutter) | 0 dépendance directe obsolète | dépendances mises à jour dans leurs contraintes ; 0 obsolète | `flutter pub outdated` |
| Image backend (PHP 8.3 Alpine) | libxml2 (élevée) | **0** élevée ou critique | Trivy |
| Image frontend (Node) | node:20 en fin de vie ; npm embarqué (brace-expansion, ip-address) | node:22, npm et corepack retirés de l'image d'exécution : **0** | Trivy |
| Image passerelle (nginx:stable-alpine) | — (nouvelle) | **0** | Trivy |
| Image base (postgres:16-alpine) | libxml2 + gosu | libxml2 corrigé (`apk upgrade`) ; **gosu : 1 critique, 25 élevées** (résiduel, § 3.1) | Trivy |

Les **141 alertes Dependabot** de GitHub portent sur la branche `main` (V1). Elles disparaîtront à la fusion de la V1.2, qui reste soumise à validation humaine.

## 2. Corrections principales

| Composant | Avant | Après | Motif |
|---|---|---|---|
| Next.js | 14.2.35 (fin de vie) | **15.5.29** | RCE (optimiseur d'images), SSRF (rewrites), déni de service (composants serveur) |
| React | 18 | **19.3** | requis par Next 15 |
| Laravel | 11.51 (fin des correctifs de sécurité) | **12.74** | avis non corrigés en 11.x |
| barryvdh/laravel-dompdf | 2.x (dompdf < 3.1.6) | **3.x** | dompdf vulnérable (SSRF, lecture de fichiers) |
| pdfjs-dist | 3.11 | **6.5** | exécution de code via un PDF malveillant ; dépendances `tar` et `canvas` vulnérables |
| zod / @hookform/resolvers | 3 / 3 | **4 / 7** | mise à jour liée |
| js-cookie, `src/lib/auth.ts` | présents (code mort) | **supprimés** | dépendance inutile |
| postcss (imbriqué dans next), brace-expansion | vulnérables | forcés par `overrides` npm | dépendances transitives |
| Images Docker | node:20, composer:2.7 | node:22, composer:2, `apk upgrade` à la construction | correctifs système |

Les adaptations de code nécessaires (API pdf.js 6, worker `pdf.worker.min.mjs`, types React 19) sont dans les commits `940e295` et `9553e89`. Aucune fonctionnalité n'a été retirée.

## 3. Vulnérabilités et risques résiduels

### 3.1 `gosu` dans l'image officielle PostgreSQL : 1 critique, 25 élevées (bibliothèque standard Go)

- **Nature** : `gosu` est un petit binaire Go qui sert seulement, au démarrage du conteneur, à passer de `root` à l'utilisateur `postgres`. Il a été compilé avec une version ancienne de la bibliothèque standard Go, dont les avis portent sur `net/http`, `crypto/x509`, etc.
- **Exploitabilité dans DGTT Hub** : **nulle en pratique**. `gosu` n'ouvre aucune connexion réseau et ne traite aucune donnée externe. Il remplace son propre processus par `postgres` en une fraction de seconde. De plus, le conteneur `db` n'est plus exposé (V1.2).
- **Traitement** : à surveiller ; mettre à jour l'image `postgres:16-alpine` dès qu'une version recompilée de `gosu` est publiée (`docker compose build --pull db`). Remplacer `gosu` par `su-exec` imposerait de forker l'image officielle, ce qui n'est pas justifié pour ce risque.

### 3.2 Politique CSP avec `'unsafe-inline'`

Next.js injecte des scripts d'amorçage en ligne. Les supprimer exige une CSP à nonce par requête, donc un middleware Next et un rendu dynamique de toutes les pages. Ce chantier est reporté. Le risque est atténué par React, qui échappe les sorties, par l'absence de `dangerouslySetInnerHTML` sur des données utilisateur, et par le cookie de session HttpOnly : même une XSS ne peut pas lire la session.

### 3.3 Mot de passe de l'écran d'affichage dans le code du navigateur

`NEXT_PUBLIC_DISPLAY_PASSWORD` (écran `/display/queue`, V1) est intégré au JavaScript livré au navigateur : c'est un simple verrou d'usage, pas un contrôle d'accès. L'écran n'affiche que les noms appelés, qui sont publics dans la salle. **Toujours ouvert après le module borne** (non traité) : à remplacer par un jeton d'appareil, sur le modèle des clés de borne (`bornes`).

### 3.4 Code PIN de configuration de l'application TV

Le PIN de l'écran de réglages de la TV vaut `2468` par défaut. Il **doit** être défini à la compilation (`--dart-define=DGTT_CONFIG_PIN=…`). La procédure figure dans `03_HTTPS_WSS.md` § 6.

### 3.5 Données au repos

La base PostgreSQL et le volume de stockage ne sont pas chiffrés par l'application. Il faut un chiffrement du disque du serveur, qui relève de l'exploitant (voir `05_DONNEES_PERSONNELLES.md` § 2.4).

### 3.6 Outils de développement

Aucun avis ouvert à la date de mesure. Les outils de développement (eslint, typescript…) ne sont de toute façon pas présents dans les images de production.

## 4. Suivi

| Action | Fréquence |
|---|---|
| `npm audit`, `composer audit`, `flutter pub outdated` | à chaque évolution, et au moins mensuellement |
| Reconstruction des images avec `--pull` (correctifs Alpine) | mensuelle |
| Scan Trivy des images construites | à chaque reconstruction |
| Revue des alertes Dependabot de la branche déployée | hebdomadaire |
