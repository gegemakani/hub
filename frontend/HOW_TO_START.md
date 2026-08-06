# Frontend — Guide de démarrage

> Next.js 14 (App Router) + TypeScript + Tailwind CSS

---

## Prérequis

Vérifier que les outils suivants sont installés :

```bash
node --version   # doit afficher v20.x ou supérieur
npm --version    # doit afficher 10.x ou supérieur
```

> Le backend Laravel doit être démarré et accessible avant de lancer le frontend. Voir `backend/HOW_TO_START.md`.

---

## Étape 1 — Se positionner dans le dossier

```bash
cd hub/frontend
```

---

## Étape 2 — Installer les dépendances Node

```bash
npm install
```

Cette commande installe tous les paquets déclarés dans `package.json` dans le dossier `node_modules/`. Durée : 30–60 secondes selon la connexion.

---

## Étape 3 — Configurer l'environnement (optionnel en dev local)

Par défaut, le frontend pointe vers `http://localhost:8000` (valeur de fallback dans `next.config.ts`). Si votre backend tourne sur un port différent, créer un fichier `.env.local` :

```bash
cp .env.example .env.local
```

Contenu de `.env.local` :

```dotenv
# URL du backend Laravel (côté navigateur)
NEXT_PUBLIC_API_URL=http://localhost:8000
```

> Ne pas modifier ce fichier si le backend tourne bien sur le port 8000.

---

## Étape 4 — Lancer le serveur de développement

```bash
npm run dev
```

L'application est disponible sur **http://localhost:3000**

Le terminal affiche :

```
▲ Next.js 14.x.x
- Local:   http://localhost:3000
- Network: http://192.168.x.x:3000
```

Ouvrir **http://localhost:3000** dans le navigateur. La page redirige automatiquement vers `/dashboard`, qui redirige vers `/login` si non connecté.

---

## Étape 5 — Se connecter

Utiliser l'un des comptes créés par le seed du backend :

| Rôle | Email | Mot de passe |
|---|---|---|
| Superviseur | superviseur@dgtt.gov | password |
| Agent Guichet | agent@dgtt.gov | password |

Le token reçu est automatiquement stocké dans le localStorage (clé `dgtt-auth`) et injecté dans toutes les requêtes suivantes.

---

## Étape 6 — Vérifier que tout fonctionne

Dans le navigateur, ouvrir les **DevTools → Réseau** et vérifier :

- `POST /api/auth/login` → `200 OK` avec un token
- `GET /api/dossiers` → `200 OK` avec la liste paginée
- `GET /api/guichets` → `200 OK` avec les 12 guichets

Si une requête retourne `404` ou `CORS error`, le backend n'est pas démarré ou `NEXT_PUBLIC_API_URL` est mal configuré.

---

## Commandes utiles au quotidien

```bash
# Démarrer le serveur de développement (hot-reload)
npm run dev

# Vérifier les types TypeScript sans compiler
npm run type-check

# Analyser et corriger le linting
npm run lint

# Construire le bundle de production
npm run build

# Démarrer le serveur de production (après build)
npm run start
```

---

## Build de production (sans Docker)

```bash
# 1. Définir l'URL de l'API dans .env.local (inscrite dans le bundle au build)
echo "NEXT_PUBLIC_API_URL=https://api.dgtt.example.com" > .env.local

# 2. Construire
npm run build

# 3. Démarrer
npm run start
# → http://localhost:3000
```

---

## Comprendre le proxy `/api/*`

En développement, Next.js proxifie automatiquement toutes les requêtes `/api/*` vers le backend via la règle définie dans `next.config.ts` :

```
Navigateur → fetch('/api/auth/login')
          → Next.js rewrite
          → http://localhost:8000/api/auth/login
          → Laravel répond
          → Next.js renvoie la réponse
```

Ce proxy évite les problèmes CORS pendant le développement. En production Docker, le serveur Next.js joint directement nginx via son nom de service interne.

---

## Problèmes fréquents

### La page reste blanche ou redirige en boucle

Le localStorage contient un token expiré ou corrompu. Effacer les données du site :

```
DevTools → Application → Local Storage → http://localhost:3000 → Supprimer dgtt-auth
```

Puis recharger la page.

### `Network Error` sur les appels API

Le backend n'est pas démarré. Vérifier :

```bash
curl http://localhost:8000/up
# doit répondre : {"status":"ok"}
```

Lancer le backend si nécessaire :

```bash
cd ../backend && php artisan serve --port=8000
```

### Erreur de type TypeScript au démarrage

```bash
npm run type-check
```

Les erreurs sont affichées avec le fichier et le numéro de ligne. En développement, Next.js affiche les erreurs de type comme des avertissements mais ne bloque pas le démarrage.

### Les styles Tailwind ne s'appliquent pas

```bash
# Relancer le serveur de développement
npm run dev
```

Tailwind génère les styles à la volée en développement. Si une classe semble manquante, vérifier qu'elle est bien dans `tailwind.config.ts` → `content` (les classes dynamiques avec interpolation de chaîne ne sont pas détectées).

### Le formulaire "Nouveau Dossier" ne charge pas les guichets

Le token n'est pas transmis ou a expiré. Se déconnecter et se reconnecter pour obtenir un nouveau token. Vérifier dans les DevTools que la requête `GET /api/guichets` retourne `200` et non `401`.

### `Error: Cannot read properties of null (reading 'role')`

Le composant a tenté de lire `user.role` avant la fin de l'hydratation Zustand. Vérifier que le composant utilise le guard `if (loading)` du hook `useAuth` :

```typescript
const { user, loading } = useAuth()
if (loading) return <Spinner />
if (!user)   return null
```
