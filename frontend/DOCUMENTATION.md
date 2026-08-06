# DGTT Hub — Documentation Frontend

> Application Next.js 14 (App Router) — Interface de gestion des dossiers DGTT

---

## Sommaire

1. [Architecture générale](#1-architecture-générale)
2. [Stack et dépendances](#2-stack-et-dépendances)
3. [Structure des dossiers](#3-structure-des-dossiers)
4. [Routing (App Router)](#4-routing-app-router)
5. [Gestion d'état — Zustand](#5-gestion-détat--zustand)
6. [Couche API — Axios](#6-couche-api--axios)
7. [Types TypeScript](#7-types-typescript)
8. [Utilitaires (lib/utils.ts)](#8-utilitaires-libutilsts)
9. [Hook useAuth](#9-hook-useauth)
10. [Composants UI](#10-composants-ui)
11. [Pages](#11-pages)
12. [Styles (Tailwind CSS)](#12-styles-tailwind-css)
13. [Sécurité et contrôle d'accès](#13-sécurité-et-contrôle-daccès)
14. [Variables d'environnement](#14-variables-denvironnement)

---

## 1. Architecture générale

```
Navigateur
    │
    ├── /login              Page publique (formulaire Sanctum)
    │
    └── /(dashboard)        Route group — layout avec Sidebar + guard auth
        ├── /dashboard      Stats par rôle
        ├── /dossiers       Liste + filtres
        ├── /dossiers/nouveau      Formulaire création
        ├── /dossiers/[id]  Détail + validation + PDF
        ├── /usagers        Liste + recherche
        ├── /usagers/[id]   Fiche usager
        └── /validations    File d'attente (superviseur)
```

**Flux d'authentification :**

```
Login → POST /api/auth/login → token Bearer → Zustand persist (localStorage)
    → Axios intercepteur injecte le token dans chaque requête
    → 401 → clearAuth() + redirect /login
```

**Séparation de responsabilités :**

| Couche | Fichier | Rôle |
|---|---|---|
| État global | `store/authStore.ts` | Token + user (persistés) |
| Transport HTTP | `lib/api.ts` | Axios instance + intercepteurs |
| Contrat de données | `types/index.ts` | Interfaces TypeScript |
| Helpers visuels | `lib/utils.ts` | cn(), formatDate, constantes |
| Logique auth | `hooks/useAuth.ts` | Wrapper store + router |
| UI réutilisable | `components/ui/` | Badge, Modal, StatCard... |
| Pages | `app/` | Next.js App Router |

---

## 2. Stack et dépendances

| Paquet | Version | Rôle |
|---|---|---|
| `next` | ^14 | Framework React (App Router) |
| `react` | ^18 | UI |
| `typescript` | ^5 | Typage statique |
| `tailwindcss` | ^3 | Styles utilitaires |
| `zustand` | ^5 | État global (persist localStorage) |
| `axios` | ^1.7 | Appels HTTP |
| `react-hook-form` | ^7 | Gestion formulaires |
| `zod` | ^3 | Validation schémas |
| `@hookform/resolvers` | ^3 | Intégration Zod ↔ RHF |
| `react-hot-toast` | ^2 | Notifications toast |
| `lucide-react` | ^0.468 | Icônes |
| `clsx` | ^2 | Classes conditionnelles |
| `tailwind-merge` | ^2 | Merge classes Tailwind sans conflits |
| `date-fns` | ^4 | Formatage dates |

---

## 3. Structure des dossiers

```
frontend/
├── Dockerfile
├── next.config.ts          ← Rewrites /api/* + output: 'standalone'
├── tailwind.config.ts
├── tsconfig.json           ← Alias @/* → ./src/*
└── src/
    ├── app/
    │   ├── layout.tsx              ← Root layout (Inter, Toaster)
    │   ├── globals.css             ← Classes Tailwind @layer components
    │   ├── page.tsx                ← redirect('/dashboard')
    │   ├── login/
    │   │   └── page.tsx
    │   └── (dashboard)/
    │       ├── layout.tsx          ← Sidebar + guard auth
    │       ├── dashboard/
    │       │   └── page.tsx
    │       ├── dossiers/
    │       │   ├── page.tsx
    │       │   ├── nouveau/
    │       │   │   └── page.tsx
    │       │   └── [id]/
    │       │       └── page.tsx
    │       ├── usagers/
    │       │   ├── page.tsx
    │       │   └── [id]/
    │       │       └── page.tsx
    │       └── validations/
    │           └── page.tsx
    ├── components/
    │   └── ui/
    │       ├── Badge.tsx
    │       ├── EmptyState.tsx
    │       ├── Modal.tsx
    │       ├── Pagination.tsx
    │       └── StatCard.tsx
    ├── hooks/
    │   └── useAuth.ts
    ├── lib/
    │   ├── api.ts
    │   └── utils.ts
    ├── store/
    │   └── authStore.ts
    └── types/
        └── index.ts
```

---

## 4. Routing (App Router)

### Route group `(dashboard)`

Le dossier `(dashboard)` est un **route group** Next.js : il ne crée pas de segment d'URL mais permet de partager un layout commun (`layout.tsx`) entre toutes ses routes enfants.

```
(dashboard)/layout.tsx    → Sidebar + guard auth appliqués à :
    /dashboard
    /dossiers
    /dossiers/nouveau
    /dossiers/[id]
    /usagers
    /usagers/[id]
    /validations
```

### Redirection racine

`app/page.tsx` redirige immédiatement vers `/dashboard` :

```typescript
import { redirect } from 'next/navigation'
export default function Home() { redirect('/dashboard') }
```

### Proxying API

`next.config.ts` relaie les appels `/api/*` vers le backend Laravel :

```typescript
async rewrites() {
  const apiBase = process.env.INTERNAL_API_URL   // Docker (serveur Next → nginx)
    || process.env.NEXT_PUBLIC_API_URL             // Dev local
    || 'http://localhost:8000'

  return [{ source: '/api/:path*', destination: `${apiBase}/api/:path*` }]
}
```

- **Dev local** : Next.js forward vers `http://localhost:8000`
- **Docker** : le serveur Next.js joint nginx via le nom de service interne `http://nginx:80`
- **Navigateur** : `NEXT_PUBLIC_API_URL` (inscrit dans le bundle JS au build)

---

## 5. Gestion d'état — Zustand

### `store/authStore.ts`

État persisté dans `localStorage` via le middleware `persist` de Zustand.

```typescript
interface AuthState {
  token: string | null
  user:  Utilisateur | null
  setAuth:         (token: string, user: Utilisateur) => void
  clearAuth:       () => void
  isSuperviseur:   () => boolean
  isAgentGuichet:  () => boolean
  isAuthenticated: () => boolean
}
```

**Clé localStorage** : `dgtt-auth`

**Persistance partielle** : seuls `token` et `user` sont sauvegardés (les fonctions sont exclues) :

```typescript
partialize: (state) => ({ token: state.token, user: state.user })
```

**Accès hors composant React** (intercepteur Axios) :

```typescript
const token = useAuthStore.getState().token
useAuthStore.getState().clearAuth()
```

**Hydratation** : au premier rendu côté client, Zustand lit le localStorage et réhydrate l'état. Le hook `useAuth` expose un flag `loading` qui est `true` jusqu'à la fin de cette hydratation, évitant les flashs de contenu non authentifié.

---

## 6. Couche API — Axios

### `lib/api.ts`

#### Instance Axios

```typescript
const api = axios.create({
  baseURL: process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  timeout: 30_000,
})
```

#### Intercepteur requête — injection du token

```typescript
api.interceptors.request.use((config) => {
  const token = useAuthStore.getState().token
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})
```

#### Intercepteur réponse — gestion 401

```typescript
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      useAuthStore.getState().clearAuth()
      if (typeof window !== 'undefined') window.location.replace('/login')
    }
    return Promise.reject(error)
  }
)
```

#### Helpers typés (fonctions nommées par domaine)

```typescript
export const authApi = {
  login:  (email, password) => api.post<AuthResponse>('/api/auth/login', { email, password }),
  logout: ()                => api.post('/api/auth/logout'),
  me:     ()                => api.get('/api/auth/me'),
}

export const dossiersApi = {
  list:    (params?) => api.get<PaginatedResponse<Dossier>>('/api/dossiers', { params }),
  get:     (id)      => api.get<{ data: Dossier }>(`/api/dossiers/${id}`),
  create:  (payload) => api.post('/api/dossiers', payload),
  valider: (id, p)   => api.post(`/api/dossiers/${id}/valider`, p),
  remise:  (id, p)   => api.post(`/api/dossiers/${id}/remise`, p),
  pdf:     (id, num) => /* téléchargement Blob automatique */,
}
```

---

## 7. Types TypeScript

Fichier : `src/types/index.ts`

### Const enums (valeurs + types)

```typescript
export const ROLES         = { AGENT: 'agent_guichet', SUPERVISEUR: 'superviseur' } as const
export const TYPE_SERVICES = { CG_NOUVELLE: 'carte_grise_nouvelle', ... } as const
export const STATUTS       = { EN_ATTENTE: 'en_attente', VALIDE: 'valide', REJETE: 'rejete' } as const
export const CATEGORIES_PERMIS = ['A','A1','B','C','D','E','F','G'] as const
```

### Interfaces principales

| Interface | Description |
|---|---|
| `Utilisateur` | Agent ou superviseur (id, nom, prenom, email, role, actif) |
| `Guichet` | Guichet physique (id, numero, libelle, actif) |
| `Usager` | Citoyen (identité complète + dossiers_count optionnel) |
| `Dossier` | Dossier central + toutes les relations optionnelles |
| `Permis` | Informations permis + catégories |
| `PermisCategorie` | Une ligne du tableau (categorie, numero, date, departement) |
| `CarteGrise` | Informations véhicule |
| `Validation` | Décision superviseur (valide/rejete + commentaire) |
| `Remise` | Remise document (provisoire/definitif) |
| `AuthResponse` | Réponse login (token + utilisateur) |
| `PaginatedResponse<T>` | Wrapper liste paginée (data, total, last_page...) |

### Interfaces de payload (requêtes → API)

| Interface | Usage |
|---|---|
| `StoreDossierPayload` | Création dossier |
| `StoreUsagerPayload` | Création usager |
| `UpdateUsagerPayload` | `Partial<StoreUsagerPayload>` |
| `ValidateDossierPayload` | `{ decision, commentaire? }` |
| `RemisePayload` | `{ type_remise, reference_document?, observations? }` |
| `PermisCategoriePayload` | Une catégorie dans le formulaire |
| `PermisPayload` | `{ categories[], ancien_numero_permis?, motif_duplicata? }` |
| `CarteGrisePayload` | Champs véhicule |

### Interfaces de filtres

| Interface | Champs |
|---|---|
| `DossierFilters` | statut, type_service, search, guichet_id, date_debut, date_fin, sort_by, sort_dir, page, per_page |
| `UsagerFilters` | search, sort_by, page, per_page |

---

## 8. Utilitaires (lib/utils.ts)

### `cn(...classes)`

Combine `clsx` et `tailwind-merge` pour fusionner les classes Tailwind sans conflits :

```typescript
cn('px-4 py-2', isActive && 'bg-blue-600', className)
```

### Formatage des dates

| Fonction | Format | Exemple |
|---|---|---|
| `formatDate(str)` | `dd/MM/yyyy` | `15/01/2025` |
| `formatDateTime(str)` | `dd/MM/yyyy HH:mm` | `15/01/2025 14:30` |
| `formatDateLong(str)` | jour complet | `mercredi 15 janvier 2025` |

Toutes gèrent `null` / `undefined` → retourne `'—'`.

### Constantes d'affichage

```typescript
STATUT_LABELS   // { en_attente: 'En attente', valide: 'Validé', rejete: 'Rejeté' }
STATUT_COLORS   // Classes Tailwind pour les badges colorés
STATUT_DOT      // Classes pour les points de statut

TYPE_SERVICE_LABELS  // { carte_grise_nouvelle: 'Carte Grise Nouvelle', ... }
TYPE_SERVICE_ICONS   // { carte_grise_nouvelle: '🚗', ... }

CATEGORIE_DESCRIPTIONS  // { A: 'Motocyclettes...', B: 'Voitures particulières', ... }
```

### `getErrorMessage(error)`

Extrait le message d'erreur d'une réponse Axios ou d'une Error native :

```typescript
// Axios error avec body { message: "...", errors: { field: [...] } }
getErrorMessage(err)  // → "Les données fournies sont invalides."
```

### `getInitials(prenom, nom)`

```typescript
getInitials('Jean', 'KOUASSI')  // → 'JK'
```

---

## 9. Hook useAuth

Fichier : `hooks/useAuth.ts`

Wrapper autour du store Zustand qui intègre le routeur Next.js.

```typescript
const {
  user,            // Utilisateur | null
  token,           // string | null
  login,           // async (email, password) → Utilisateur
  logout,          // async () → void (révoque + redirect /login)
  loading,         // boolean — true pendant l'hydratation Zustand
  isSuperviseur,   // boolean
  isAgentGuichet,  // boolean
  isAuthenticated, // boolean
} = useAuth()
```

**Gestion de l'hydratation** : le flag `loading` est `false` uniquement après le premier rendu côté client (hydratation localStorage). Cela permet au `(dashboard)/layout.tsx` d'afficher un spinner au lieu de rediriger prématurément.

```typescript
const [hydrated, setHydrated] = useState(false)
useEffect(() => { setHydrated(true) }, [])
// loading = !hydrated
```

---

## 10. Composants UI

### `Badge` (`components/ui/Badge.tsx`)

**`StatutBadge`** : badge coloré selon le statut d'un dossier.

```tsx
<StatutBadge statut="en_attente" withDot />
// → badge amber avec point de couleur
```

**`Badge`** : badge générique à 7 variantes (`default`, `blue`, `purple`, `green`, `amber`, `red`, `gray`).

**`CategorieBadge`** : cercle bleu DGTT avec la lettre de la catégorie.

```tsx
<CategorieBadge categorie="B" />
// → cercle #1e3a5f avec "B"
```

---

### `EmptyState` (`components/ui/EmptyState.tsx`)

Écran vide avec icône, titre, description optionnelle et slot action.

```tsx
<EmptyState
  icon={FileText}
  title="Aucun dossier"
  description="Créez votre premier dossier."
  action={<Link href="/dossiers/nouveau" className="btn-primary">Créer</Link>}
/>
```

---

### `Modal` (`components/ui/Modal.tsx`)

Modal accessible : fermeture par `Escape`, clic sur overlay, `overflow:hidden` sur `<body>`.

```tsx
<Modal open={open} onClose={() => setOpen(false)} title="Confirmer" size="md">
  <p>Contenu du modal...</p>
  <ModalFooter>
    <button onClick={() => setOpen(false)} className="btn-secondary">Annuler</button>
    <button className="btn-primary">Confirmer</button>
  </ModalFooter>
</Modal>
```

Tailles disponibles : `sm` (384px), `md` (448px), `lg` (672px).

---

### `Pagination` (`components/ui/Pagination.tsx`)

Pagination complète avec fenêtre de numéros (delta=2), ellipses, boutons première/dernière/précédente/suivante.

```tsx
<Pagination
  page={page}
  lastPage={lastPage}
  total={total}
  perPage={20}
  onChange={(p) => setPage(p)}
/>
// Affiche aussi "21–40 sur 150"
// Rend null si lastPage <= 1
```

---

### `StatCard` (`components/ui/StatCard.tsx`)

Carte de statistique avec icône colorée, valeur, label, tendance optionnelle, skeleton de chargement.

```tsx
<StatCard
  label="Dossiers en attente"
  value={42}
  icon={Clock}
  color="amber"
  loading={isLoading}
  trend={{ value: +5, label: "ce mois" }}
/>
```

6 variantes de couleur : `blue`, `amber`, `green`, `red`, `purple`, `gray`.

---

## 11. Pages

### `app/login/page.tsx`

Formulaire de connexion avec :
- Validation Zod (email + password requis)
- Bouton show/hide password
- Toast de succès avec prénom de l'utilisateur
- Redirect `/dashboard` après connexion
- Comptes de test affichés en dessous (dev)

---

### `app/(dashboard)/layout.tsx`

Layout partagé de toutes les pages authentifiées :

- **Guard** : si `!user` après hydratation → `router.replace('/login')`
- **Spinner** pendant `loading` (hydratation Zustand)
- **Sidebar fixe** (w-64) avec :
  - Logo DGTT
  - Navigation filtrée par rôle (`roles` dans chaque `navItem`)
  - Initiales de l'utilisateur + rôle en bas
  - Bouton déconnexion

| Nav item | Roles |
|---|---|
| Tableau de bord | agent_guichet, superviseur |
| Dossiers | agent_guichet, superviseur |
| Usagers | agent_guichet, superviseur |
| Validations | superviseur uniquement |

---

### `app/(dashboard)/dashboard/page.tsx`

- **5 StatCards** : total dossiers, en attente, validés, rejetés, total usagers
- **Tableau des dossiers récents** (5 derniers)
- Skeleton de chargement pendant fetch

---

### `app/(dashboard)/dossiers/page.tsx`

- **Filtres** : recherche texte, statut, type de service
- **Tableau** paginé : numéro, usager, service, guichet, agent, date, statut
- Bouton "Nouveau dossier" visible uniquement pour les agents guichet
- Pagination avec chevrons prev/next

---

### `app/(dashboard)/dossiers/nouveau/page.tsx`

Formulaire multi-section avec react-hook-form + Zod :

1. **Type de service** : 4 radio cards visuelles
2. **Attribution guichet** : select chargé depuis `/api/guichets`
3. **Usager** : toggle "Nouvel usager" / "Usager existant"
   - Nouveau : grille de champs (nom, prénom, naissance, lieu, sexe, nationalité, adresse, téléphone, CNI)
   - Existant : autocomplete avec debounce 300ms sur `/api/usagers?search=...`
4. **Informations spécifiques** :
   - Carte grise duplicata → grille véhicule
   - Permis → liste dynamique de catégories (`useFieldArray`) avec ajout/suppression

Carte grise **nouvelle** affiche uniquement un message de redirection (pas de formulaire).

---

### `app/(dashboard)/dossiers/[id]/page.tsx`

Vue détail complète + actions :

**Colonne principale :**
- Fiche usager (grille dl/dd)
- Informations véhicule (si carteGrise)
- Tableau des catégories permis (si permis)

**Colonne latérale :**
- Traitement : guichet, agent, date soumission
- Validation : décision + commentaire + superviseur (si validé/rejeté)
- Remise : type + date + référence (si remise effectuée)
- Motif de rejet (si rejeté)

**Actions dans l'en-tête :**

| Bouton | Condition | Rôle requis |
|---|---|---|
| Télécharger PDF | Toujours (pour superviseur) | superviseur |
| Traiter | statut = en_attente | superviseur |
| Remise | statut = valide AND !remise | agent ou superviseur |

**Modal validation** : radio valider/rejeter, textarea commentaire (obligatoire si rejet), désactivé tant que commentaire vide en cas de rejet.

**Modal remise** : radio provisoire/définitif, champ référence optionnel.

---

### `app/(dashboard)/validations/page.tsx`

File d'attente réservée aux superviseurs :
- Redirige vers `/dashboard` si role ≠ superviseur
- Charge uniquement les dossiers `statut = en_attente`
- Bouton "Traiter" → redirige vers `/dossiers/[id]`

---

### `app/(dashboard)/usagers/page.tsx`

- Recherche texte en temps réel (debounce implicite via onChange)
- Tableau paginé avec lien "Détail →" et lien vers dossiers filtrés

---

### `app/(dashboard)/usagers/[id]/page.tsx`

Fiche usager complète :
- **Grille d'identité** : tous les champs
- **3 mini-cards** : total dossiers, en attente, validés
- **Tableau des dossiers** de cet usager (chargés via `?usager_id={id}`)

---

## 12. Styles (Tailwind CSS)

### Classes utilitaires custom (`globals.css`)

Définies dans `@layer components` :

| Classe | Usage |
|---|---|
| `.btn-primary` | Bouton principal bleu DGTT |
| `.btn-secondary` | Bouton secondaire gris |
| `.btn-danger` | Bouton destructif rouge |
| `.btn-success` | Bouton confirmation vert |
| `.card` | Container blanc avec shadow et border |
| `.input` | Champ de saisie avec focus ring |
| `.label` | Étiquette de formulaire |
| `.select` | Menu déroulant |

### Couleur principale

```css
--dgtt-primary: #1e3a5f   /* Bleu marine institutionnel */
--dgtt-secondary: #f59e0b /* Ambre */
```

Palette étendue dans `tailwind.config.ts` sous la clé `colors.dgtt.500`.

---

## 13. Sécurité et contrôle d'accès

### Côté client

| Protection | Mécanisme |
|---|---|
| Routes non authentifiées | Guard dans `(dashboard)/layout.tsx` — redirect `/login` |
| Boutons par rôle | `user?.role === 'superviseur'` conditionnel dans le JSX |
| Formulaire nouveau dossier | Redirect si role ≠ `agent_guichet` |
| Page validations | Redirect si role ≠ `superviseur` |

### Côté API

Le frontend s'appuie sur les réponses HTTP `403` et `401` du backend :
- **401** → intercepteur Axios → `clearAuth()` + redirect `/login`
- **403** → l'UI masque les boutons concernés avant même l'appel

### Token

- Stocké dans `localStorage` via Zustand persist (clé `dgtt-auth`)
- Durée de vie : 7 jours (définie côté backend)
- Révoqué côté serveur à la déconnexion
- Injecté automatiquement dans chaque requête Axios

---

## 14. Variables d'environnement

Créer `frontend/.env.local` (non versionné) :

```dotenv
# URL de l'API — visible dans le navigateur (inscrite dans le bundle JS au build)
NEXT_PUBLIC_API_URL=http://localhost:8000

# URL interne — utilisée uniquement par le serveur Next.js (Docker uniquement)
# En dehors de Docker, ne pas définir cette variable.
# INTERNAL_API_URL=http://nginx:80
```

| Variable | Côté | Description |
|---|---|---|
| `NEXT_PUBLIC_API_URL` | Navigateur + Serveur | URL publique de l'API Laravel |
| `INTERNAL_API_URL` | Serveur uniquement | URL interne Docker pour les rewrites server-side |

> `NEXT_PUBLIC_*` est inscrit dans le bundle JavaScript **au moment du build**. Si vous changez cette valeur, un rebuild est nécessaire.
