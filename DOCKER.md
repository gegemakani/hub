# Déploiement Docker — DGTT Hub

## Prérequis

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Windows/macOS) ou Docker Engine + Compose v2 (Linux)
- Ports **3097**, **8000** et **8080** libres sur la machine

---

## Architecture des conteneurs

| Service    | Image                  | Port exposé | Rôle                              |
|------------|------------------------|-------------|-----------------------------------|
| `db`       | `postgres:16-alpine`   | —           | Base de données PostgreSQL        |
| `backend`  | Build `./backend`      | —           | Laravel (PHP-FPM)                 |
| `nginx`    | `nginx:alpine`         | **8000**    | Reverse-proxy → PHP-FPM           |
| `reverb`   | Build `./backend`      | **8080**    | WebSocket temps réel (Laravel Reverb) |
| `frontend` | Build `./frontend`     | **3097**    | Interface Next.js                 |

---

## Déploiement pas à pas

### Étape 1 — Créer le fichier `.env`

Copier le modèle fourni à la racine du projet :

```bash
cp .env.docker .env
```

### Étape 2 — Générer la clé d'application Laravel

```bash
docker compose run --rm backend php artisan key:generate --show
```

Copier la valeur affichée (commence par `base64:...`) et la coller dans `.env` :

```
APP_KEY=base64:VotreClé==
```

### Étape 3 — Remplir les variables obligatoires dans `.env`

Ouvrir `.env` et mettre à jour au minimum ces valeurs :

```env
# IP ou hostname de la machine (sans http:// ni port)
# Exemples : localhost  |  192.168.1.50  |  dgtt.gouv.cg
SERVER_HOST=localhost

APP_KEY=base64:...              # ← généré à l'étape 2

DB_PASSWORD=MotDePasseDB        # choisir un mot de passe fort
ADMIN_PASSWORD=MotDePasseAdmin  # compte admin créé au 1er démarrage
ADMIN_EMAIL=admin@dgtt.gov

REVERB_APP_KEY=clé-aléatoire    # générer avec : openssl rand -hex 16
REVERB_APP_SECRET=secret-aléatoire

DISPLAY_PASSWORD=dgtt2024       # mot de passe de l'écran file d'attente
```

> **Important :** `SERVER_HOST` est inscrit dans le bundle JavaScript du frontend **au moment du build**. Si vous changez l'adresse après coup, relancez `docker compose up --build -d`.

### Étape 4 — Lancer l'application

**Option A — Script automatique (recommandé)**

```bash
bash deploy.sh
```

Le script vérifie que les valeurs par défaut ont bien été remplacées avant de lancer le déploiement.

**Option B — Manuellement**

```bash
docker compose up --build -d
```

### Étape 5 — Vérifier le démarrage

```bash
docker compose ps
docker compose logs -f
```

Attendre que `backend` affiche `==> Démarrage PHP-FPM…` — cela signifie que les migrations et le seed ont été exécutés.

---

## Accès à l'application

Une fois tous les conteneurs démarrés :

| Interface             | URL                                    |
|-----------------------|----------------------------------------|
| Application frontend  | `http://<SERVER_HOST>:3097`            |
| API Laravel           | `http://<SERVER_HOST>:8000/api`        |
| WebSocket (Reverb)    | `ws://<SERVER_HOST>:8080`              |
| Écran file d'attente  | `http://<SERVER_HOST>:3097/display/queue` |

---

## Identifiants par défaut

| Compte            | Email               | Mot de passe                        |
|-------------------|---------------------|-------------------------------------|
| Administrateur    | `admin@dgtt.gov`    | valeur de `ADMIN_PASSWORD` dans `.env` |
| Écran d'affichage | —                   | valeur de `DISPLAY_PASSWORD` dans `.env` (défaut : `dgtt2024`) |

> Le mot de passe administrateur est celui que vous avez renseigné dans `ADMIN_PASSWORD` avant le premier démarrage. Il n'y a pas de valeur par défaut — le template `.env.docker` contient un placeholder (`ChangezCeMotDePasse!`) que vous devez remplacer. Si vous oubliez la valeur utilisée, réinitialisez-la via :
> ```bash
> docker compose exec backend php artisan tinker --execute="App\Models\Utilisateur::where('role','administrateur')->first()->update(['password' => bcrypt('NouveauMotDePasse')])"
> ```

---

## Initialisation automatique

Au premier démarrage, le conteneur `backend` exécute automatiquement :

1. Découverte des packages Laravel
2. Mise en cache de la configuration, des routes et des vues
3. Migrations (`php artisan migrate --force`)
4. Seed initial : 12 guichets (G01–G12) + compte administrateur

Ces opérations sont idempotentes — elles sont sans effet lors des redémarrages suivants.

---

## Commandes utiles

```bash
# Voir les logs en temps réel
docker compose logs -f

# Logs d'un service spécifique
docker compose logs -f backend
docker compose logs -f frontend

# Redémarrer un service sans rebuild
docker compose restart backend

# Rebuilder et relancer après une modification de code
docker compose up --build -d

# Arrêter l'application (données conservées)
docker compose down

# Arrêter ET supprimer les données (base de données effacée)
docker compose down -v

# Accéder au shell du backend
docker compose exec backend sh

# Lancer une commande Artisan
docker compose exec backend php artisan <commande>
```

---

## Mise à jour de l'application

```bash
git pull
docker compose up --build -d
```

Les migrations sont rejouées automatiquement au redémarrage du conteneur `backend`.

---

## Dépannage

**Le frontend affiche des erreurs de connexion à l'API**
→ Vérifier que `SERVER_HOST` dans `.env` correspond bien à l'adresse depuis laquelle le navigateur accède à la machine. Rebuilder avec `docker compose up --build -d` après toute modification.

**Le backend est en boucle de redémarrage**
→ `APP_KEY` est probablement manquante ou incorrecte. Vérifier `.env` puis :
```bash
docker compose restart backend
```

**Les WebSockets ne fonctionnent pas**
→ S'assurer que le port `8080` n'est pas bloqué par un pare-feu. Vérifier les logs Reverb :
```bash
docker compose logs -f reverb
```

**Réinitialiser complètement la base de données**
```bash
docker compose down -v
docker compose up -d
```
