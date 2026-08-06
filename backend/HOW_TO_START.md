# Backend — Guide de démarrage

> Laravel 11 + PostgreSQL + Sanctum

---

## Prérequis

Vérifier que les outils suivants sont installés :

```bash
php --version        # doit afficher PHP 8.2 ou supérieur
composer --version   # doit afficher Composer 2.x
psql --version       # doit afficher PostgreSQL 15 ou supérieur
```

Extensions PHP requises (vérifier avec `php -m`) :

```
pdo_pgsql   pgsql   gd   mbstring   xml   zip   opcache   bcmath
```

---

## Étape 1 — Récupérer le code

```bash
cd hub/backend
```

---

## Étape 2 — Installer les dépendances PHP

```bash
composer install
```

> Cette commande télécharge tous les paquets déclarés dans `composer.json` et génère l'autoloader PSR-4 dans `vendor/`.

---

## Étape 3 — Configurer l'environnement

```bash
cp .env.example .env
```

Ouvrir `.env` et renseigner les paramètres obligatoires :

```dotenv
# ── Base de données ───────────────────────────────
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=dgtt_hub       # nom de la base à créer à l'étape 4
DB_USERNAME=postgres       # votre utilisateur PostgreSQL
DB_PASSWORD=               # votre mot de passe PostgreSQL

# ── Application ───────────────────────────────────
APP_URL=http://localhost:8000
APP_TIMEZONE=Africa/Brazzaville
```

Laisser `APP_KEY` vide pour l'instant, il sera généré à l'étape 5.

---

## Étape 4 — Créer la base de données PostgreSQL

Se connecter à PostgreSQL :

```bash
psql -U postgres
```

Puis créer la base :

```sql
CREATE DATABASE dgtt_hub;
\q
```

Ou en une seule commande :

```bash
psql -U postgres -c "CREATE DATABASE dgtt_hub;"
```

---

## Étape 5 — Générer la clé applicative

```bash
php artisan key:generate
```

Cette commande remplit automatiquement `APP_KEY` dans `.env`. Elle est nécessaire pour le chiffrement des sessions et des données sensibles.

---

## Étape 6 — Exécuter les migrations et les seeders

```bash
php artisan migrate --seed
```

Cette commande :

1. Crée les **8 tables** dans la base de données dans l'ordre correct
2. Crée la **séquence PostgreSQL** `seq_dossier_numero` (numérotation automatique des dossiers)
3. Ajoute les **12 guichets** G01 à G12 (`GuichetSeeder`)
4. Crée les **2 comptes utilisateurs** de test (`UtilisateurSeeder`)
5. Génère **20 dossiers de démonstration** (`DossierSeeder`)

Résultat attendu :

```
INFO  Running migrations.
  2024_01_01_000001 ✓  create_utilisateurs_table
  2024_01_01_000002 ✓  create_guichets_table
  2024_01_01_000003 ✓  create_usagers_table
  2024_01_01_000004 ✓  create_dossiers_table
  2024_01_01_000005 ✓  create_cartes_grises_table
  2024_01_01_000006 ✓  create_permis_table
  2024_01_01_000007 ✓  create_validations_table
  2024_01_01_000008 ✓  create_remises_table

INFO  Seeding database.
  GuichetSeeder ✓
  UtilisateurSeeder ✓
  DossierSeeder ✓
```

---

## Étape 7 — Lancer le serveur de développement

```bash
php artisan serve --port=8000
```

L'API est disponible sur **http://localhost:8000**

Tester que l'API répond :

```bash
curl http://localhost:8000/up
# → {"status": "ok"}

curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"superviseur@dgtt.gov","password":"password"}'
# → {"token":"...","utilisateur":{...}}
```

---

## Comptes disponibles après le seed

| Rôle | Email | Mot de passe |
|---|---|---|
| Superviseur | superviseur@dgtt.gov | password |
| Agent Guichet | agent@dgtt.gov | password |

---

## Réinitialiser la base de données

Pour repartir d'une base vide (toutes les données supprimées) :

```bash
php artisan migrate:fresh --seed
```

---

## Commandes utiles au quotidien

```bash
# Voir toutes les routes API enregistrées
php artisan route:list --path=api

# Vider les caches (config, routes, vues)
php artisan optimize:clear

# Accéder au REPL interactif Laravel
php artisan tinker

# Lancer uniquement les migrations sans seed
php artisan migrate

# Vérifier l'état des migrations
php artisan migrate:status

# Générer la clé si perdue
php artisan key:generate

# Voir les logs en temps réel
tail -f storage/logs/laravel.log
```

---

## Problèmes fréquents

### `SQLSTATE[08006] Connection refused`

La base de données PostgreSQL n'est pas démarrée ou les paramètres de `.env` sont incorrects. Vérifier :

```bash
# Linux/Mac
pg_isready -h 127.0.0.1 -p 5432

# Windows (PowerShell)
Test-NetConnection -ComputerName localhost -Port 5432
```

### `could not find driver` (pdo_pgsql)

L'extension PHP `pdo_pgsql` n'est pas activée. Sur Ubuntu/Debian :

```bash
sudo apt install php8.3-pgsql
```

Sur Windows avec XAMPP : décommenter `extension=pdo_pgsql` et `extension=pgsql` dans `php.ini`.

### `APP_KEY` vide après `cp .env.example .env`

```bash
php artisan key:generate
```

### `relation "seq_dossier_numero" does not exist`

La migration `create_dossiers_table` n'a pas été exécutée complètement. Relancer :

```bash
php artisan migrate:fresh --seed
```

### Erreur 403 sur les routes superviseur

Le compte utilisé n'a pas le rôle `superviseur`. Vérifier avec tinker :

```bash
php artisan tinker
>>> App\Models\Utilisateur::where('email','votre@email.com')->first()->role
```
