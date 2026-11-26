# DGTT Hub V1.2 — Rapport d'audit initial (sécurité)

> **Date :** 25/11/2026
> **Branche de travail :** `security-kiosk-v1.2`, créée à partir de `v1.1` (commit `2241302`). `main` (V1 en production) et `v1.1` ne sont pas modifiées.
> **Méthode :** lecture du code, `npm audit`, `composer audit`, `flutter pub outdated`, inspection de la configuration Docker et Nginx et de l'historique Git.

---

## 1. Synthèse

| Domaine | Niveau de risque | Constat principal |
|---|:-:|---|
| Dépendances web (npm) | 🔴 Critique | Next.js 14.2.35 est en fin de vie : RCE dans l'optimiseur d'images, SSRF, déni de service. 27 alertes, dont 2 critiques et 16 élevées. |
| Dépendances serveur (Composer) | 🔴 Critique | Laravel 11.51 : contournement d'authentification (TokenGuard). 55 avis : dompdf, guzzle, symfony, commonmark… |
| Communications | 🔴 Élevé | Tout circule en HTTP et WS non chiffrés. API (8000), Reverb (8080) et frontend (3097) sont exposés directement. |
| Authentification | 🟠 Élevé | Jeton Bearer stocké dans le `localStorage` (exposé à toute faille XSS). Aucun verrouillage par compte, connexions des agents non journalisées. |
| Pièces justificatives | 🔴 Élevé | Preuves de réouverture sur le disque **public**, URL directe sans authentification (selon le serveur : soit accessibles à tous, soit introuvables). |
| Moindre privilège | 🟠 Moyen | Le rôle **appelant** peut lister tous les usagers et tous les dossiers via l'API. |
| Journal d'audit | 🟠 Moyen | Il ne trace que l'administrateur. Les consultations sensibles des autres rôles ne sont pas tracées. Le journal est modifiable par l'application. |
| Données personnelles | 🟠 Moyen | Synthèse vocale web via Google (les noms des usagers sortent du réseau). Exports sans traçabilité de leur diffusion. |
| Sauvegardes | 🔴 Élevé | Scripts manuels uniquement : pas de planification, pas de chiffrement, pas de copie externe, pas d'alerte. Pièces justificatives non sauvegardées. |
| Continuité | 🟠 Moyen | Pas de RPO/RTO ni de procédure de basculement. Serveur unique. |
| Migrations | 🟠 Moyen | `AUTO_MIGRATE=true` par défaut. Valeurs par défaut faibles acceptées par `docker-compose.yml` (`dgtt@2024`, `dgtt-reverb-secret`). |
| Application TV | 🟡 Faible | HTTPS par défaut, déjà en place. Il manque la confiance envers une autorité de certification interne, sans laquelle le HTTPS est impossible sur le réseau local. |
| Images Docker | 🟠 Moyen | `node:20-alpine` en fin de vie depuis le 30/04/2026. `composer:2.7` ancien. |
| Historique Git | 🟢 Faible | Aucun mot de passe réel trouvé. `frontend/.env.local` est versionné : il contient la clé **publique** Reverb, sans secret, mais ne devrait pas l'être. |

---

## 2. Audit des dépendances

### 2.1 Chiffres vérifiés

| Source | Total | Critique | Élevée | Moyenne | Faible |
|---|---:|---:|---:|---:|---:|
| GitHub Dependabot (branche `main`, V1) | 141 | 7 | 61 | 62 | 11 |
| `npm audit` (branche de travail) | 27 paquets | 2 | 16 | 9 | 0 |
| `composer audit` (branche de travail) | 55 avis / 15 paquets | 1 | 20 | 23 | 11* |
| `flutter pub outdated` (application TV) | 0 dépendance directe obsolète | — | — | — | — |

\* Avis Composer sans gravité renseignée comptés en faible.

Les 141 alertes de Dependabot portent sur `main` et sont comptées **par avis**, et non par paquet. Elles se recoupent avec la liste ci-dessus. Le détail paquet par paquet, avant et après correction, figure dans `02_VULNERABILITES.md`.

### 2.2 Analyse d'exploitabilité (alertes critiques et élevées)

| Paquet | Version | Exploitable dans DGTT Hub ? | Correction retenue |
|---|---|---|---|
| **next** | 14.2.35 (dernière 14.x) | **Oui, en partie.** Serveur exposé au réseau, routes `rewrites` utilisées (SSRF), composants serveur (DoS). L'optimiseur d'images est désactivé (`unoptimized`), mais sa route existe. | Passage à **15.5.29** + React 19 (le saut le plus court qui corrige tout). Blocage de `/_next/image` dans Nginx en défense supplémentaire. |
| **laravel/framework** | 11.51.0 | Faible : le `TokenGuard` vulnérable n'est pas utilisé (garde Sanctum). La règle e-mail CRLF est utilisée à la création de comptes. | Mise à jour en **11.x** (dernière version), sans changement majeur. |
| **dompdf** (via barryvdh 2.x) | < 3.1.6 | Faible : les PDF sont générés depuis nos gabarits, sans contenu utilisateur HTML ou SVG. | **barryvdh/laravel-dompdf 3.x** (dompdf 3.1.6+). |
| **guzzle / psr7 / symfony / commonmark / flysystem** | divers | Faible à moyen (bibliothèques transitives). | `composer update` dans les contraintes existantes. |
| **axios** | 1.x | Moyen (client HTTP du navigateur). | Mise à jour mineure. |
| **pdfjs-dist** | 3.11 | Faible : il n'ouvre que nos propres formulaires vierges (outils de calibrage). | Passage en 4.x+ (corrige aussi `tar`, `canvas` et `node-pre-gyp`, tirés en transitif). |
| **js-cookie** | 3.0.5 | Nul : utilisé uniquement par `lib/auth.ts`, du code **mort**. | **Suppression** de la dépendance et du fichier. |
| **zod** | 3.x | Nul côté serveur (validation dans le navigateur). | Passage en 4.x (un seul formulaire concerné). |
| **eslint-config-next, glob, minimatch, typescript-eslint** | — | Nul : outils de développement, absents des images de production. | Mise à jour avec Next. Le résiduel éventuel est documenté. |
| **postcss** | ≤ 8.5.22 | Nul en exécution (build uniquement). | Mise à jour mineure. |

---

## 3. Constats sur le code et la configuration

| # | Constat | Fichiers | Risque |
|---|---|---|---|
| C1 | Preuves stockées sur le disque `public`, URL `asset('storage/…')` sans contrôle | `ReouvertureController.php`, `ReouvertureResource.php` | Fuite de pièces justificatives |
| C2 | Jeton Bearer dans le `localStorage` (store Zustand persistant) | `frontend/src/store/authStore.ts`, `lib/api.ts` | Vol de session via XSS |
| C3 | Aucune limite de tentatives **par compte** (12/min par IP seulement), échecs de connexion non journalisés | `AuthController.php`, `routes/api.php` | Attaque par force brute, absence de traces |
| C4 | Routes `usagers` et `dossiers` ouvertes au rôle appelant | `routes/api.php` | Accès à des données au-delà du besoin |
| C5 | Journal d'audit limité aux actions de l'administrateur et modifiable (pas de protection en base) | `JournaliserActionsAdministrateur.php`, table `journal_audit` | Traçabilité insuffisante |
| C6 | `/api/tts` appelle Google Translate (noms des usagers envoyés à l'extérieur). `espeak-ng` est installé mais inutilisé. | `routes/api.php`, `backend/Dockerfile` | Données personnelles transmises hors réseau |
| C7 | API, Reverb et frontend exposés en clair (8000, 8080, 3097), sans en-têtes de sécurité | `docker-compose.yml`, `backend/docker/nginx.conf` | Interception, absence de HSTS |
| C8 | Valeurs par défaut faibles acceptées (`ADMIN_PASSWORD:-dgtt@2024`, `REVERB_APP_SECRET:-dgtt-reverb-secret`) | `docker-compose.yml`, `deploy.sh` | Déploiement avec des secrets connus |
| C9 | `AUTO_MIGRATE=true` par défaut | `docker-compose.yml`, `entrypoint.sh` | Migration sans sauvegarde préalable |
| C10 | Sauvegardes non planifiées, non chiffrées, locales, sans pièces justificatives, sans alerte | `scripts/db/` | Perte de données, fuite d'une sauvegarde |
| C11 | `frontend/.env.local` versionné | `frontend/.env.local` | Mauvaise pratique (pas de secret) |
| C12 | `node:20-alpine` en fin de vie, `composer:2.7` | `frontend/Dockerfile`, `backend/Dockerfile` | Correctifs système absents |
| C13 | Application TV : pas de confiance possible envers un certificat interne, le HTTP réseau local étant le seul mode utilisable aujourd'hui | `dgtt_hub_tv/android` | Obligation de rester en HTTP |

**Points sains confirmés :**
- autorisations contrôlées côté serveur (corrigées en V1.1) ;
- requêtes paramétrées partout ; les rares SQL bruts utilisent des liaisons `?`, sans concaténation de données utilisateur ;
- échappement automatique React et Blade, aucun `dangerouslySetInnerHTML` ;
- PostgreSQL non exposé ;
- commandes destructrices interdites en production ;
- mots de passe hachés en bcrypt.

---

## 4. Plan d'intervention

| Phase | Travaux | Fichiers principaux |
|---|---|---|
| 3 | Mises à jour Composer (11.x, dompdf 3), npm (Next 15.5.29, React 19, axios, zod 4, pdfjs 4+), suppression de `js-cookie` et `lib/auth.ts`, images Docker (`node:22`, `composer:2`) | `composer.*`, `package*.json`, Dockerfiles |
| 4 | **Passerelle Nginx unique** en HTTPS (443) avec redirection depuis le port 80, TLS 1.2/1.3, en-têtes de sécurité, WSS vers Reverb sur `/app`. Services internes non exposés. Certificats : autorité interne DGTT (réseau local) **ou** certificat public. Renouvellement automatique. | `docker/gateway/`, `docker-compose.yml`, `scripts/tls/` |
| 4 | Application TV : confiance envers l'autorité interne DGTT, WSS sur 443 par défaut, HTTP seulement par option explicite | `dgtt_hub_tv/android`, `server_config.dart` |
| 5 | **Sanctum en mode SPA** : cookie de session `HttpOnly`, `Secure` et `SameSite=Lax`, protection CSRF, sessions en base, **session unique préservée**, expiration d'inactivité, limitation par compte, journalisation des connexions | `AuthController`, `bootstrap/app.php`, `config/session.php`, frontend `api.ts`, `authStore.ts` |
| 6 | Preuves sur un disque **privé** et téléchargement authentifié et journalisé (les fichiers existants restent lisibles). Moindre privilège (appelant). Journal étendu aux consultations sensibles de tous les rôles. **Journal protégé en base** (trigger interdisant `UPDATE` et `DELETE`). TTS local `espeak-ng`, Google seulement sur option. | Contrôleurs, routes, middleware, migration |
| 7 | Sauvegarde automatique **chiffrée** (AES-256 + clé RSA publique : le serveur ne peut pas relire ses propres sauvegardes), base + pièces justificatives, SHA-256, rotation, copie externe, alerte. Restauration vérifiée automatiquement : volumes, relations, pièces, rapport. | `scripts/backup/`, minuteurs `systemd` ou `cron` |
| 8 | Plan de continuité : RPO/RTO, serveur secondaire en reprise à chaud (restauration quotidienne), procédures d'incident | `docs/securite/` |
| 9 | Tests automatisés de sécurité (droits, CSRF, session, XSS, injection, preuves, journal) et tests de résilience | `backend/tests/` |
| 10 et 11 | Documentation, recette, commits thématiques, publication de `security-kiosk-v1.2` | `docs/securite/` |

**Règles respectées pendant toute la durée des travaux :**
- pas de modification de `main` ni de `v1.1` ;
- tests sur une base **copie** uniquement ;
- migrations additives et réversibles ;
- aucun déploiement ;
- aucune fusion sans validation humaine.
