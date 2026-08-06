# DGTT Hub — Gestion des Usagers

Système de gestion des dossiers usagers de la **Direction Générale des Transports Terrestres** du Congo.

Permet aux agents de guichet de saisir des demandes (carte grise duplicata, permis de conduire) et aux superviseurs de les valider, rejeter et imprimer en PDF.

---

## Sommaire

1. [Stack technique](#1-stack-technique)
2. [Prérequis](#2-prérequis)
3. [Installation — Développement local](#3-installation--développement-local)
   - [3.1 Backend Laravel](#31-backend-laravel)
   - [3.2 Frontend Next.js](#32-frontend-nextjs)
4. [Installation — Docker](#4-installation--docker)
5. [Comptes par défaut](#5-comptes-par-défaut)
6. [Fonctionnalités](#6-fonctionnalités)
7. [Workflow métier](#7-workflow-métier)
8. [Structure du projet](#8-structure-du-projet)
9. [API Reference](#9-api-reference)
10. [Variables d'environnement](#10-variables-denvironnement)
11. [Commandes utiles](#11-commandes-utiles)

---

## 1. Stack technique

| Couche | Technologie | Version |
|---|---|---|
| Frontend | Next.js (App Router) + TypeScript | 14 |
| Styles | Tailwind CSS | 3 |
| État client | Zustand (persist localStorage) | 5 |
| Formulaires | react-hook-form + Zod | 7 / 3 |
| Backend | Laravel | 11 |
| Auth | Laravel Sanctum (Bearer token) | 4 |
| Base de données | PostgreSQL | 16 |
| PDF | barryvdh/laravel-dompdf | 2 |
| Conteneurs | Docker + Docker Compose | — |

---

## 2. Prérequis

### Développement local

| Outil | Version minimale |
|---|---|
| PHP | 8.2 |
| Composer | 2 |
| Node.js | 20 |
| npm | 10 |
| PostgreSQL | 15 |

Extensions PHP requises : `pdo_pgsql`, `pgsql`, `mbstring`, `xml`, `gd`, `zip`, `opcache`

### Docker

| Outil | Version minimale |
|---|---|
| Docker | 24 |
| Docker Compose | v2.20 |

---

## 3. Installation — Développement local

### 3.1 Backend Laravel

#### Étape 1 — Cloner et se positionner

```bash
git clone <url-du-repo> dgtt-hub
cd dgtt-hub/backend
```

#### Étape 2 — Installer les dépendances PHP

```bash
composer install
```

#### Étape 3 — Configurer l'environnement

```bash
cp .env.example .env
```

Ouvrir `.env` et renseigner les paramètres PostgreSQL :

```dotenv
APP_KEY=          # sera généré à l'étape suivante
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=dgtt_hub
DB_USERNAME=postgres
DB_PASSWORD=votre_mot_de_passe
```

#### Étape 4 — Générer la clé applicative

```bash
php artisan key:generate
```

#### Étape 5 — Créer la base de données

Se connecter à PostgreSQL et créer la base :

```sql
CREATE DATABASE dgtt_hub;
```

Ou depuis le terminal :

```bash
psql -U postgres -c "CREATE DATABASE dgtt_hub;"
```

#### Étape 6 — Exécuter les migrations et les seeders

```bash
php artisan migrate --seed
```

Cette commande crée les 8 tables, la séquence PostgreSQL `seq_dossier_numero`, les 12 guichets (G01–G12), les comptes utilisateurs de test, et 20 dossiers de démonstration.

#### Étape 7 — Lancer le serveur

```bash
php artisan serve --port=8000
```

L'API est disponible sur **http://localhost:8000**

---

### 3.2 Frontend Next.js

#### Étape 1 — Se positionner dans le dossier

```bash
cd dgtt-hub/frontend
```

#### Étape 2 — Installer les dépendances Node

```bash
npm install
```

#### Étape 3 — Configurer l'environnement (optionnel)

Par défaut le frontend pointe vers `http://localhost:8000`. Pour surcharger :

```bash
cp .env.example .env.local
# puis éditer NEXT_PUBLIC_API_URL si besoin
```

#### Étape 4 — Lancer le serveur de développement

```bash
npm run dev
```

L'application est disponible sur **http://localhost:3000**

> Les appels `/api/*` sont automatiquement relayés vers le backend Laravel via la règle `rewrites` de `next.config.ts`.

---

## 4. Installation — Docker

La stack Docker lance 4 services : **PostgreSQL**, **PHP-FPM (Laravel)**, **Nginx** et **Next.js**.

### Étape 1 — Créer le fichier d'environnement racine

```bash
cd dgtt-hub
cp .env.docker .env
```

### Étape 2 — Générer la clé Laravel

```bash
docker compose run --rm backend php artisan key:generate --show
```

Copier la valeur affichée (`base64:…`) et la coller dans `.env` :

```dotenv
APP_KEY=base64:VOTRE_CLE_ICI==
```

### Étape 3 — Construire et démarrer les conteneurs

```bash
docker compose up --build -d
```

La première fois, Docker télécharge les images de base et compile les deux applications (~3–5 minutes).

### Étape 4 — Vérifier que les services sont actifs

```bash
docker compose ps
```

Tous les services doivent afficher l'état `running` ou `healthy`.

### Étape 5 — Exécuter les seeders (première fois uniquement)

Les migrations s'exécutent automatiquement au démarrage du conteneur `backend`. Lancer ensuite les seeders :

```bash
docker compose exec backend php artisan db:seed
```

### Étape 6 — Accéder à l'application

| Service | URL |
|---|---|
| Application web (Next.js) | http://localhost:3000 |
| API Laravel | http://localhost:8000 |
| PostgreSQL | localhost:5432 |

### Arrêter les conteneurs

```bash
docker compose down
```

Pour supprimer également les volumes (base de données effacée) :

```bash
docker compose down -v
```

---

## 5. Comptes par défaut

Créés par `UtilisateurSeeder` :

| Rôle | Email | Mot de passe |
|---|---|---|
| Superviseur | superviseur@dgtt.gov | password |
| Agent Guichet | agent@dgtt.gov | password |

> En production, changer les mots de passe immédiatement via `php artisan tinker` ou un endpoint d'administration.

---

## 6. Fonctionnalités

### Agent Guichet

- Créer un dossier pour un usager nouveau ou existant
- Sélectionner le type de service :
  - **Carte grise nouvelle** → message de redirection (traité ailleurs)
  - **Carte grise duplicata** → saisie des informations véhicule
  - **Permis nouveau / duplicata** → ajout dynamique de catégories (A, A1, B, C, D, E, F, G)
- Attribuer un guichet (G01 à G12)
- Rechercher un usager existant (auto-complétion)
- Enregistrer la remise du document (provisoire ou définitive)
- Consulter ses propres dossiers

### Superviseur

- Voir tous les dossiers (tous agents confondus)
- Valider ou rejeter un dossier avec commentaire obligatoire en cas de rejet
- Télécharger un PDF du dossier validé
- Accéder à la file de validation (dossiers `en_attente` uniquement)
- Consulter les dossiers et usagers

---

## 7. Workflow métier

```
┌─────────────────────────────────────────────────────────┐
│                    ARRIVÉE USAGER                       │
└───────────────────────┬─────────────────────────────────┘
                        │
                        ▼
              Attribution guichet
                  (G01 – G12)
                        │
                        ▼
           Saisie dossier par l'agent
        (usager + service + informations)
                        │
                        ▼
              Statut : EN ATTENTE
                        │
          ┌─────────────┴──────────────┐
          ▼                            ▼
   Superviseur valide          Superviseur rejette
   (commentaire opt.)          (commentaire requis)
          │                            │
          ▼                            ▼
   Statut : VALIDÉ              Statut : REJETÉ
          │
          ▼
    Impression PDF
          │
          ▼
    Remise document
  (provisoire / définitif)
```

**Numérotation des dossiers** : générée automatiquement par une séquence PostgreSQL au format `PREFIX-AAAA-NNNNN` :

| Service | Préfixe | Exemple |
|---|---|---|
| Carte grise nouvelle | CG-N | CG-N-2025-00001 |
| Carte grise duplicata | CG-D | CG-D-2025-00002 |
| Permis nouveau | PM-N | PM-N-2025-00003 |
| Permis duplicata | PM-D | PM-D-2025-00004 |

---

## 8. Structure du projet

```
dgtt-hub/
├── docker-compose.yml          # Orchestration 4 services
├── .env.docker                 # Template variables Docker
│
├── backend/                    # API Laravel 11
│   ├── Dockerfile
│   ├── docker/
│   │   ├── nginx.conf          # Reverse proxy PHP-FPM
│   │   ├── opcache.ini         # OPcache production
│   │   └── entrypoint.sh      # Migration + cache au démarrage
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── DossierController.php
│   │   │   │   ├── UsagerController.php
│   │   │   │   ├── GuichetController.php
│   │   │   │   ├── ValidationController.php
│   │   │   │   ├── RemiseController.php
│   │   │   │   └── PdfController.php
│   │   │   ├── Middleware/
│   │   │   │   └── CheckRole.php
│   │   │   ├── Requests/
│   │   │   │   ├── StoreDossierRequest.php
│   │   │   │   ├── StoreUsagerRequest.php
│   │   │   │   └── ValidationRequest.php
│   │   │   └── Resources/
│   │   │       ├── DossierResource.php
│   │   │       ├── UsagerResource.php
│   │   │       └── ValidationResource.php
│   │   └── Models/
│   │       ├── Utilisateur.php
│   │       ├── Usager.php
│   │       ├── Dossier.php     # boot() → séquence PostgreSQL
│   │       ├── CarteGrise.php
│   │       ├── Permis.php
│   │       ├── PermisCategorie.php
│   │       ├── Validation.php
│   │       ├── Remise.php
│   │       └── Guichet.php
│   ├── database/
│   │   ├── migrations/         # 8 migrations (dont séquence seq_dossier_numero)
│   │   └── seeders/
│   │       ├── GuichetSeeder.php       # G01 – G12
│   │       ├── UtilisateurSeeder.php   # superviseur + agent
│   │       └── DossierSeeder.php       # 20 dossiers de démo
│   └── resources/views/pdf/
│       ├── layouts/base.blade.php      # Layout DomPDF partagé
│       ├── dossier.blade.php
│       ├── permis.blade.php
│       └── carte_grise.blade.php
│
└── frontend/                   # Next.js 14 App Router
    ├── Dockerfile
    ├── next.config.ts          # Rewrites API + output standalone
    └── src/
        ├── app/
        │   ├── layout.tsx              # Root layout (Toaster)
        │   ├── page.tsx                # Redirect → /dashboard
        │   ├── login/
        │   │   └── page.tsx            # Formulaire connexion
        │   └── (dashboard)/
        │       ├── layout.tsx          # Sidebar + guard auth
        │       ├── dashboard/
        │       │   └── page.tsx        # Stats par rôle
        │       ├── dossiers/
        │       │   ├── page.tsx        # Liste + filtres + pagination
        │       │   ├── nouveau/
        │       │   │   └── page.tsx    # Formulaire création
        │       │   └── [id]/
        │       │       └── page.tsx    # Détail + validation + PDF
        │       ├── usagers/
        │       │   ├── page.tsx        # Liste + recherche
        │       │   └── [id]/
        │       │       └── page.tsx    # Fiche usager + dossiers
        │       └── validations/
        │           └── page.tsx        # File d'attente superviseur
        ├── components/ui/
        │   ├── Badge.tsx       # StatutBadge, Badge, CategorieBadge
        │   ├── EmptyState.tsx
        │   ├── Modal.tsx       # + ModalFooter
        │   ├── Pagination.tsx
        │   └── StatCard.tsx
        ├── hooks/
        │   └── useAuth.ts      # Wrapper Zustand + router
        ├── lib/
        │   ├── api.ts          # Axios + intercepteurs + helpers typés
        │   └── utils.ts        # cn(), formatDate, STATUT_*, TYPE_SERVICE_*
        ├── store/
        │   └── authStore.ts    # Zustand persist (localStorage)
        └── types/
            └── index.ts        # Tous les types TypeScript
```

---

## 9. API Reference

Toutes les routes sont préfixées par `/api`. Le token Bearer doit être inclus dans l'en-tête `Authorization` pour les routes authentifiées.

```
Authorization: Bearer <token>
```

### Authentification

| Méthode | Route | Accès | Description |
|---|---|---|---|
| `POST` | `/api/auth/login` | Public | Connexion — retourne le token |
| `POST` | `/api/auth/logout` | Authentifié | Révocation du token |
| `GET` | `/api/auth/me` | Authentifié | Profil de l'utilisateur connecté |

**Exemple de connexion :**

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"superviseur@dgtt.gov","password":"password"}'
```

**Réponse :**

```json
{
  "token": "1|abc123...",
  "utilisateur": {
    "id": 1,
    "nom": "KOUASSI",
    "prenom": "Jean",
    "email": "superviseur@dgtt.gov",
    "role": "superviseur"
  }
}
```

---

### Guichets

| Méthode | Route | Accès | Description |
|---|---|---|---|
| `GET` | `/api/guichets` | Authentifié | Liste des 12 guichets actifs |

---

### Usagers

| Méthode | Route | Accès | Description |
|---|---|---|---|
| `GET` | `/api/usagers` | Authentifié | Liste paginée (filtre `search`) |
| `POST` | `/api/usagers` | Authentifié | Créer un usager |
| `GET` | `/api/usagers/{id}` | Authentifié | Détail d'un usager |
| `PUT` | `/api/usagers/{id}` | Authentifié | Modifier un usager |

**Paramètres GET `/api/usagers` :**

| Paramètre | Type | Description |
|---|---|---|
| `search` | string | Recherche sur nom, prénom, CNI (ilike) |
| `page` | integer | Numéro de page (défaut : 1) |
| `per_page` | integer | Résultats par page (défaut : 20, max : 100) |

---

### Dossiers

| Méthode | Route | Accès | Description |
|---|---|---|---|
| `GET` | `/api/dossiers` | Authentifié | Liste paginée (voir filtres) |
| `POST` | `/api/dossiers` | Agent / Superviseur | Créer un dossier |
| `GET` | `/api/dossiers/{id}` | Authentifié | Détail complet d'un dossier |
| `POST` | `/api/dossiers/{id}/valider` | **Superviseur** | Valider ou rejeter |
| `POST` | `/api/dossiers/{id}/remise` | Authentifié | Enregistrer la remise |
| `GET` | `/api/dossiers/{id}/pdf` | **Superviseur** | Télécharger le PDF |

**Paramètres GET `/api/dossiers` :**

| Paramètre | Valeurs | Description |
|---|---|---|
| `statut` | `en_attente`, `valide`, `rejete` | Filtrer par statut |
| `type_service` | `carte_grise_nouvelle`, `carte_grise_duplicata`, `permis_nouveau`, `permis_duplicata` | Filtrer par service |
| `search` | string | Numéro de dossier ou nom usager |
| `page` | integer | Numéro de page |
| `per_page` | integer | Résultats par page |

> Les agents guichet ne voient que leurs propres dossiers. Les superviseurs voient tous les dossiers.

**Exemple de création d'un dossier (permis nouveau) :**

```bash
curl -X POST http://localhost:8000/api/dossiers \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{
    "usager_id": 1,
    "guichet_id": 3,
    "type_service": "permis_nouveau",
    "permis": {
      "categories": [
        {
          "categorie": "B",
          "numero_permis": "CG-2024-00123",
          "date_obtention": "2024-01-15",
          "departement": "Brazzaville"
        }
      ]
    }
  }'
```

**Exemple de validation :**

```bash
curl -X POST http://localhost:8000/api/dossiers/1/valider \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"decision":"valide","commentaire":"Dossier complet et conforme."}'
```

---

## 10. Variables d'environnement

### Backend (`backend/.env`)

| Variable | Défaut | Description |
|---|---|---|
| `APP_KEY` | — | Clé de chiffrement Laravel (générer avec `artisan key:generate`) |
| `APP_ENV` | `local` | Environnement (`local`, `production`) |
| `APP_DEBUG` | `true` | Activer les traces d'erreur |
| `APP_URL` | `http://localhost:8000` | URL de base de l'API |
| `DB_CONNECTION` | `pgsql` | Driver base de données |
| `DB_HOST` | `127.0.0.1` | Hôte PostgreSQL |
| `DB_PORT` | `5432` | Port PostgreSQL |
| `DB_DATABASE` | `dgtt_hub` | Nom de la base |
| `DB_USERNAME` | — | Utilisateur PostgreSQL |
| `DB_PASSWORD` | — | Mot de passe PostgreSQL |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:3000` | Domaines autorisés (Sanctum) |

### Frontend (`frontend/.env.local`)

| Variable | Défaut | Description |
|---|---|---|
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000` | URL de l'API (côté navigateur) |
| `INTERNAL_API_URL` | — | URL interne serveur (Docker uniquement) |

### Docker (`.env` racine)

| Variable | Défaut | Description |
|---|---|---|
| `APP_KEY` | — | Clé Laravel (obligatoire) |
| `DB_DATABASE` | `dgtt_hub` | Nom de la base PostgreSQL |
| `DB_USERNAME` | `dgtt` | Utilisateur PostgreSQL |
| `DB_PASSWORD` | `secret` | Mot de passe PostgreSQL |

---

## 11. Commandes utiles

### Backend

```bash
# Lancer les migrations uniquement
php artisan migrate

# Réinitialiser la BDD et relancer les seeders
php artisan migrate:fresh --seed

# Vider tous les caches
php artisan optimize:clear

# Accès au REPL Laravel
php artisan tinker

# Vérifier les routes enregistrées
php artisan route:list --path=api
```

### Frontend

```bash
# Développement avec hot-reload
npm run dev

# Vérification des types TypeScript
npm run type-check

# Build de production
npm run build

# Démarrer le serveur de production (après build)
npm run start
```

### Docker

```bash
# Démarrer en arrière-plan
docker compose up -d

# Afficher les logs en temps réel
docker compose logs -f

# Logs d'un seul service
docker compose logs -f backend

# Exécuter une commande dans un conteneur
docker compose exec backend php artisan tinker
docker compose exec db psql -U dgtt -d dgtt_hub

# Reconstruire un seul service après modification
docker compose up --build -d frontend

# Arrêter sans supprimer les volumes
docker compose down

# Arrêter et supprimer les volumes (BDD effacée)
docker compose down -v
```

---

## Licence

Usage interne DGTT — tous droits réservés.
