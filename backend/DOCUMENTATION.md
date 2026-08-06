# DGTT Hub — Documentation Backend

> API REST Laravel 11 — Gestion des dossiers usagers de la Direction Générale des Transports Terrestres

---

## Sommaire

1. [Architecture générale](#1-architecture-générale)
2. [Stack et dépendances](#2-stack-et-dépendances)
3. [Structure des dossiers](#3-structure-des-dossiers)
4. [Base de données](#4-base-de-données)
5. [Modèles Eloquent](#5-modèles-eloquent)
6. [Authentification (Sanctum)](#6-authentification-sanctum)
7. [Middleware](#7-middleware)
8. [Form Requests](#8-form-requests)
9. [Controllers](#9-controllers)
10. [API Resources](#10-api-resources)
11. [Génération PDF (DomPDF)](#11-génération-pdf-dompdf)
12. [Routes API](#12-routes-api)
13. [Seeders](#13-seeders)
14. [Gestion des erreurs](#14-gestion-des-erreurs)

---

## 1. Architecture générale

L'API suit le pattern **MVC REST** de Laravel avec la couche supplémentaire des Form Requests (validation) et API Resources (sérialisation).

```
Requête HTTP
    │
    ▼
routes/api.php          → définition des routes
    │
    ▼
Middleware              → auth:sanctum, role:superviseur, throttle
    │
    ▼
FormRequest             → validation + autorisation
    │
    ▼
Controller              → logique métier, transactions DB
    │
    ▼
Model / Eloquent        → accès données, relations, scopes
    │
    ▼
API Resource            → sérialisation JSON conditionnelle
    │
    ▼
Réponse JSON
```

Toutes les routes sont **sans état** (stateless). L'authentification repose sur des **tokens Bearer** Sanctum, sans cookies ni sessions CSRF.

---

## 2. Stack et dépendances

| Paquet | Version | Rôle |
|---|---|---|
| `laravel/framework` | ^11.9 | Framework principal |
| `laravel/sanctum` | ^4.0 | Authentification par token Bearer |
| `barryvdh/laravel-dompdf` | ^2.2 | Génération PDF |
| PHP | ^8.2 | Langage (match, named args, fibers) |
| PostgreSQL | 15+ | Base de données (séquence, ilike, CHECK) |

Extensions PHP requises : `pdo_pgsql`, `pgsql`, `gd`, `mbstring`, `zip`, `xml`, `opcache`

---

## 3. Structure des dossiers

```
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── AuthController.php
│   │   │   ├── DossierController.php
│   │   │   ├── GuichetController.php
│   │   │   ├── PdfController.php
│   │   │   ├── RemiseController.php
│   │   │   ├── UsagerController.php
│   │   │   └── ValidationController.php
│   │   ├── Middleware/
│   │   │   └── CheckRole.php
│   │   ├── Requests/
│   │   │   ├── IndexDossierRequest.php
│   │   │   ├── LoginRequest.php
│   │   │   ├── RemiseRequest.php
│   │   │   ├── StoreDossierRequest.php
│   │   │   ├── StoreUsagerRequest.php
│   │   │   ├── UpdateUsagerRequest.php
│   │   │   └── ValidationRequest.php
│   │   └── Resources/
│   │       ├── CarteGriseResource.php
│   │       ├── DossierResource.php
│   │       ├── GuichetResource.php
│   │       ├── PermisCategorieResource.php
│   │       ├── PermisResource.php
│   │       ├── RemiseResource.php
│   │       ├── UsagerResource.php
│   │       ├── UtilisateurResource.php
│   │       └── ValidationResource.php
│   ├── Models/
│   │   ├── CarteGrise.php
│   │   ├── Dossier.php
│   │   ├── Guichet.php
│   │   ├── Permis.php
│   │   ├── PermisCategorie.php
│   │   ├── Remise.php
│   │   ├── Usager.php
│   │   ├── Utilisateur.php
│   │   └── Validation.php
│   └── Providers/
│       └── AppServiceProvider.php
├── bootstrap/
│   └── app.php                     ← Configuration globale (Laravel 11)
├── config/
│   └── auth.php                    ← Guard "api" par défaut
├── database/
│   ├── migrations/                 ← 8 fichiers ordonnés
│   └── seeders/
│       ├── DatabaseSeeder.php
│       ├── GuichetSeeder.php
│       ├── UtilisateurSeeder.php
│       └── DossierSeeder.php
├── resources/views/pdf/
│   ├── layouts/
│   │   └── base.blade.php          ← Layout DomPDF partagé
│   ├── dossier.blade.php
│   ├── permis.blade.php
│   └── carte_grise.blade.php
├── routes/
│   └── api.php
├── docker/
│   ├── nginx.conf
│   ├── opcache.ini
│   └── entrypoint.sh
├── Dockerfile
└── .env.example
```

---

## 4. Base de données

### Schéma PostgreSQL

#### Table `utilisateurs`

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | bigint | PK, auto-increment |
| `nom` | varchar(100) | NOT NULL |
| `prenom` | varchar(100) | NOT NULL |
| `email` | varchar(255) | UNIQUE, NOT NULL |
| `password` | varchar(255) | NOT NULL (bcrypt) |
| `role` | varchar(20) | CHECK IN ('agent_guichet','superviseur') |
| `actif` | boolean | DEFAULT true |
| `deleted_at` | timestamp | SoftDeletes |

Index : `idx_utilisateurs_actif_role (actif, role)`

#### Table `guichets`

| Colonne | Type | Description |
|---|---|---|
| `id` | bigint | PK |
| `numero` | varchar(10) | Ex: `G01`, unique |
| `libelle` | varchar(100) | Ex: `Guichet 01` |
| `actif` | boolean | Activé/désactivé |

#### Table `usagers`

| Colonne | Type | Contrainte |
|---|---|---|
| `id` | bigint | PK |
| `nom` | varchar(100) | NOT NULL |
| `prenom` | varchar(100) | NOT NULL |
| `date_naissance` | date | NOT NULL |
| `lieu_naissance` | varchar(150) | NOT NULL |
| `sexe` | char(1) | CHECK IN ('M','F') |
| `nationalite` | varchar(100) | DEFAULT 'Congolaise' |
| `adresse` | text | NOT NULL |
| `telephone` | varchar(20) | nullable |
| `numero_cni` | varchar(50) | nullable, unique |

Index full-text : `idx_usagers_search (nom, prenom)` + `idx_usagers_cni (numero_cni)`

#### Table `dossiers`

| Colonne | Type | Description |
|---|---|---|
| `id` | bigint | PK |
| `numero_dossier` | varchar(30) | UNIQUE, généré via séquence PostgreSQL |
| `usager_id` | FK | → usagers |
| `guichet_id` | FK | → guichets |
| `agent_id` | FK | → utilisateurs |
| `type_service` | varchar(30) | CHECK IN (4 valeurs) |
| `statut` | varchar(20) | DEFAULT 'en_attente' |
| `motif_rejet` | text | nullable |
| `date_soumission` | timestamp | DEFAULT NOW() |

Index : `idx_dossiers_statut_service`, `idx_dossiers_agent_statut`

#### Séquence PostgreSQL `seq_dossier_numero`

Créée en migration, consommée par le model `Dossier` lors de chaque `INSERT`. Garantit l'unicité sans conditions de course, même en cas de requêtes simultanées.

```sql
SELECT nextval('seq_dossier_numero') AS val;
-- → 1, 2, 3, ... jamais de doublon
```

Format final : `{PREFIX}-{YYYY}-{NNNNN}`

| Service | Préfixe |
|---|---|
| carte_grise_nouvelle | `CGN` |
| carte_grise_duplicata | `CGD` |
| permis_nouveau | `PN` |
| permis_duplicata | `PD` |

#### Table `cartes_grises`

Liée à `dossiers` (1-to-1). Champs : `immatriculation`, `marque_vehicule`, `modele_vehicule`, `annee_vehicule`, `numero_chassis`, `couleur`, `usage`, `ancienne_immatriculation`, `motif_duplicata`.

#### Table `permis`

Liée à `dossiers` (1-to-1). Champs : `ancien_numero_permis`, `motif_duplicata`.

#### Table `permis_categories`

Liée à `permis` (1-to-many). Contrainte d'unicité `(permis_id, categorie)`.

| Categorie | CHECK |
|---|---|
| A, A1, B, C, D, E, F, G | Validé en base |

#### Table `validations`

Liée à `dossiers` (1-to-1). Champs : `superviseur_id`, `decision` (CHECK IN 'valide','rejete'), `commentaire`, `date_validation`.

#### Table `remises`

Liée à `dossiers` (1-to-1). Champs : `agent_id`, `type_remise` (CHECK IN 'provisoire','definitif'), `reference_document`, `observations`, `date_remise`.

---

## 5. Modèles Eloquent

### `Utilisateur`

```php
// Étend Authenticatable pour Sanctum
class Utilisateur extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    // Rôles
    public function isSuperviseur(): bool  { return $this->role === 'superviseur'; }
    public function isAgentGuichet(): bool { return $this->role === 'agent_guichet'; }

    // Scopes
    public function scopeActif(Builder $q)       { return $q->where('actif', true); }
    public function scopeSuperviseurs(Builder $q) { return $q->where('role', 'superviseur'); }

    // Relations
    public function dossiers(): HasMany  // dossiers créés par cet agent
}
```

### `Dossier`

Le modèle central. Son `boot()` consomme la séquence PostgreSQL pour générer le numéro automatiquement :

```php
protected static function boot(): void
{
    parent::boot();
    static::creating(function (Dossier $dossier): void {
        if (empty($dossier->numero_dossier)) {
            $dossier->numero_dossier = self::genererNumero($dossier->type_service);
        }
    });
}

public static function genererNumero(string $typeService): string
{
    $prefix   = self::PREFIXES[$typeService] ?? 'DOS';
    $annee    = now()->format('Y');
    $sequence = DB::selectOne('SELECT nextval(\'seq_dossier_numero\') AS val')->val;
    return sprintf('%s-%s-%05d', $prefix, $annee, $sequence);
}
```

**Scopes disponibles :**

| Scope | Description |
|---|---|
| `enAttente()` | WHERE statut = 'en_attente' |
| `valide()` | WHERE statut = 'valide' |
| `rejete()` | WHERE statut = 'rejete' |
| `parAgent($id)` | WHERE agent_id = $id |
| `search($term)` | ILIKE sur numero_dossier et nom/prénom usager |

**Relations :**

| Méthode | Type | Cible |
|---|---|---|
| `usager()` | BelongsTo | Usager |
| `guichet()` | BelongsTo | Guichet |
| `agent()` | BelongsTo | Utilisateur |
| `carteGrise()` | HasOne | CarteGrise |
| `permis()` | HasOne | Permis |
| `validation()` | HasOne | Validation |
| `remise()` | HasOne | Remise |

### `PermisCategorie`

```php
public const CATEGORIES = ['A', 'A1', 'B', 'C', 'D', 'E', 'F', 'G'];

public const DESCRIPTIONS = [
    'A'  => 'Motocyclettes (> 50 cm³)',
    'A1' => 'Motocyclettes légères (≤ 125 cm³)',
    'B'  => 'Voitures particulières',
    'C'  => 'Poids lourds (> 3,5 t)',
    'D'  => 'Autobus et autocars',
    'E'  => 'Véhicules avec remorque',
    'F'  => 'Tricycles à moteur',
    'G'  => 'Engins agricoles',
];
```

---

## 6. Authentification (Sanctum)

L'API utilise Sanctum en mode **token Bearer uniquement** (pas de cookies SPA).

### Flux de connexion

```
POST /api/auth/login
  { "email": "...", "password": "..." }

← 200 OK
  {
    "token": "1|abc123...",
    "token_type": "Bearer",
    "expires_in": 604800,    // 7 jours en secondes
    "utilisateur": { ... }
  }
```

Le token est créé avec une expiration à **7 jours** :

```php
$token = $user->createToken('api-token', ['*'], now()->addDays(7));
```

### Utilisation du token

Toutes les requêtes authentifiées doivent inclure l'en-tête :

```
Authorization: Bearer 1|abc123...
```

### Déconnexion

```
POST /api/auth/logout
Authorization: Bearer ...

← 200 OK  { "message": "Déconnecté avec succès." }
```

Le token courant est révoqué côté serveur via `$request->user()->currentAccessToken()->delete()`.

---

## 7. Middleware

### `auth:sanctum`

Valide le token Bearer dans l'en-tête `Authorization`. Retourne `401` si absent ou expiré.

### `throttle:60,1`

Rate limiting : 60 requêtes par minute par IP. Les routes de login ont un throttle plus strict : `throttle:10,1` (10/min).

### `CheckRole` (alias `role`)

```php
// Usage dans les routes
Route::middleware('role:superviseur')->group(...)

// Implémentation
public function handle(Request $request, Closure $next, string ...$roles): Response
{
    if (! $request->user() || ! in_array($request->user()->role, $roles)) {
        return response()->json(['message' => 'Accès non autorisé.'], 403);
    }
    return $next($request);
}
```

L'alias `role` est enregistré dans `bootstrap/app.php` :

```php
$middleware->alias(['role' => CheckRole::class]);
```

---

## 8. Form Requests

### `StoreDossierRequest`

Valide dynamiquement selon `type_service` :

- **Commun** : `usager_id`, `guichet_id`, `type_service`
- **carte_grise_duplicata** : champs `carte_grise.*` obligatoires
- **permis_nouveau / permis_duplicata** : tableau `permis.categories` requis, chaque entrée validée (categorie, numero_permis, date_obtention, departement)

Règle `withValidator()` : vérifie l'unicité des catégories dans la même demande.

```php
public function withValidator($validator): void
{
    $validator->after(function ($v) {
        $categories = collect($this->input('permis.categories', []))->pluck('categorie')->filter();
        if ($categories->count() !== $categories->unique()->count()) {
            $v->errors()->add('permis.categories', 'Chaque catégorie ne peut apparaître qu\'une seule fois.');
        }
    });
}
```

### `ValidationRequest`

- `authorize()` → vérifie que l'utilisateur est superviseur
- `decision` : requis, IN('valide','rejete')
- `commentaire` : requis et min:10 caractères si `decision === 'rejete'`
- `withValidator()` → vérifie que le dossier est encore `en_attente`

### `LoginRequest`

- `email` : requis, format email valide
- `password` : requis, min:1

---

## 9. Controllers

### `AuthController`

| Méthode | Route | Description |
|---|---|---|
| `login()` | POST /api/auth/login | Vérifie les credentials, crée un token Sanctum |
| `logout()` | POST /api/auth/logout | Révoque le token courant |
| `me()` | GET /api/auth/me | Retourne l'utilisateur connecté via UtilisateurResource |

### `DossierController`

| Méthode | Route | Description |
|---|---|---|
| `index()` | GET /api/dossiers | Liste paginée avec filtres ; scope par agent si role=agent_guichet |
| `store()` | POST /api/dossiers | Crée le dossier + sous-document (carte_grise ou permis) dans une transaction DB |
| `show()` | GET /api/dossiers/{id} | Détail complet avec toutes les relations chargées |

La méthode `store()` utilise `DB::beginTransaction()` et `match()` pour créer le sous-document correct :

```php
DB::beginTransaction();
try {
    $dossier = Dossier::create([...]);

    match ($dossier->type_service) {
        'carte_grise_duplicata' => $dossier->carteGrise()->create([...]),
        'permis_nouveau',
        'permis_duplicata'      => $this->creerPermis($dossier, $data),
        default                 => null,
    };

    DB::commit();
} catch (\Throwable $e) {
    DB::rollBack();
    throw $e;
}
```

### `ValidationController`

`store()` : valide ou rejette un dossier. Met à jour `statut` et `motif_rejet` sur le dossier, crée l'entrée dans `validations`.

### `RemiseController`

`store()` : enregistre la remise d'un document validé. Vérifie que le statut est `valide` et qu'aucune remise n'existe déjà.

### `PdfController`

`dossier()` : charge le dossier complet, sélectionne le template Blade selon `type_service`, génère le PDF via DomPDF et retourne un stream inline.

### `UsagerController`

CRUD complet avec recherche `ilike` sur nom, prénom, CNI.

### `GuichetController`

`index()` : retourne tous les guichets actifs (pas de pagination — 12 entrées max).

---

## 10. API Resources

Toutes les relations sont chargées **conditionnellement** via `whenLoaded()` pour éviter les N+1 :

```php
// DossierResource
'usager'     => new UsagerResource($this->whenLoaded('usager')),
'validation' => new ValidationResource($this->whenLoaded('validation')),
'permis'     => new PermisResource($this->whenLoaded('permis')),
'carte_grise'=> new CarteGriseResource($this->whenLoaded('carteGrise')),
```

Les compteurs utilisent `whenCounted()` :

```php
// UsagerResource
'dossiers_count' => $this->whenCounted('dossiers'),
```

Accessors exposés côté API (calculés par les modèles) :

| Resource | Champs calculés |
|---|---|
| Dossier | `type_service_label`, `statut_label`, `est_permis`, `est_carte_grise` |
| Usager | `nom_complet`, `age`, `sexe_libelle` |
| Utilisateur | `nom_complet`, `role_libelle` |
| Validation | `decision_label`, `est_valide` |
| Remise | `type_remise_label`, `est_definitif` |

---

## 11. Génération PDF (DomPDF)

### Configuration

```php
// PdfController
$pdf = Pdf::loadView("pdf.{$template}", ['dossier' => $dossier])
    ->setPaper('a4', 'portrait')
    ->setOption('dpi', 150)
    ->setOption('isHtml5ParserEnabled', true)
    ->setOption('isRemoteEnabled', false);

return $pdf->stream("DGTT-{$dossier->numero_dossier}.pdf");
```

### Templates Blade

| Template | Type service |
|---|---|
| `pdf.permis` | permis_nouveau, permis_duplicata |
| `pdf.carte_grise` | carte_grise_duplicata |
| `pdf.dossier` | fallback générique |

Chaque template `@extends('pdf.layouts.base')` et surcharge :
- `@yield('header-color')` — couleur d'en-tête spécifique
- `@yield('content')` — contenu principal du PDF
- `@yield('section-bg')` — couleur de fond des sections

Le layout `base.blade.php` inclut : entête institutionnel, filigrane pour les dossiers rejetés, pied de page fixe avec numéro de dossier, zone de signature.

### Accès

Réservé aux superviseurs (`role:superviseur` middleware) et uniquement pour les dossiers dont le statut est `valide`.

---

## 12. Routes API

Fichier : `routes/api.php`

```
Préfixe global /api appliqué par bootstrap/app.php
```

### Public (throttle: 10 req/min)

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/auth/login` | Connexion |

### Authentifié — auth:sanctum (throttle: 60 req/min)

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/auth/logout` | Déconnexion |
| GET | `/api/auth/me` | Profil connecté |
| GET | `/api/guichets` | Liste des guichets |
| GET | `/api/usagers` | Liste usagers (paginée) |
| POST | `/api/usagers` | Créer usager |
| GET | `/api/usagers/{id}` | Détail usager |
| PUT/PATCH | `/api/usagers/{id}` | Modifier usager |
| GET | `/api/dossiers` | Liste dossiers (paginée) |
| POST | `/api/dossiers` | Créer dossier |
| GET | `/api/dossiers/{id}` | Détail dossier |
| POST | `/api/dossiers/{id}/remise` | Enregistrer remise |

### Superviseur uniquement — role:superviseur

| Méthode | Route | Description |
|---|---|---|
| POST | `/api/dossiers/{id}/valider` | Valider / rejeter |
| GET | `/api/dossiers/{id}/pdf` | Télécharger PDF |

### Filtres GET `/api/dossiers`

| Paramètre | Type | Description |
|---|---|---|
| `statut` | string | `en_attente`, `valide`, `rejete` |
| `type_service` | string | Les 4 valeurs du service |
| `search` | string | Numéro dossier ou nom usager |
| `guichet_id` | integer | Filtrer par guichet |
| `date_debut` | date | Soumis après cette date |
| `date_fin` | date | Soumis avant cette date |
| `sort_by` | string | `date_soumission`, `numero_dossier`, `statut` |
| `sort_dir` | string | `asc`, `desc` |
| `page` | integer | Numéro de page |
| `per_page` | integer | Résultats/page (max 100) |

> Les agents guichet ne voient que leurs propres dossiers (`WHERE agent_id = {id}`). Les superviseurs voient tout.

---

## 13. Seeders

### `GuichetSeeder`

Crée les 12 guichets de G01 à G12 via `Guichet::upsert()` (idempotent).

### `UtilisateurSeeder`

Crée 2 comptes (idempotent via `firstOrCreate`) :

| Email | Rôle | Mot de passe |
|---|---|---|
| superviseur@dgtt.gov | superviseur | password |
| agent@dgtt.gov | agent_guichet | password |

### `DossierSeeder`

Génère 20 dossiers de démonstration (5 par type de service) avec usagers fictifs, répartis sur plusieurs guichets, avec des statuts variés (en_attente, valide, rejete).

---

## 14. Gestion des erreurs

Configurée dans `bootstrap/app.php`, toutes les exceptions sur les routes `/api/*` sont transformées en JSON :

| Exception | Code HTTP | Message |
|---|---|---|
| `AuthenticationException` | 401 | Non authentifié |
| `NotFoundHttpException` | 404 | Ressource introuvable |
| `ValidationException` | 422 | Tableau des erreurs par champ |
| `HttpException` | (code natif) | Message de l'exception |
| Toute autre | 500 | Erreur serveur interne |

```php
// Format erreurs de validation (422)
{
  "message": "Les données fournies sont invalides.",
  "errors": {
    "type_service": ["Le champ type service est obligatoire."],
    "permis.categories": ["Chaque catégorie ne peut apparaître qu'une seule fois."]
  }
}
```
