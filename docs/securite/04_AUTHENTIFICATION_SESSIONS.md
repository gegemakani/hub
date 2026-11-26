# DGTT Hub V1.2 — Authentification, sessions et droits

## 1. Mécanisme

L'interface web utilise **Laravel Sanctum en mode SPA**, avec un cookie de session. **Aucun jeton n'est stocké ni manipulé par le JavaScript.**

```
Navigateur                                   Passerelle → Laravel
   │ GET  /sanctum/csrf-cookie  ───────────────►  cookie XSRF-TOKEN (lisible JS)
   │ POST /api/auth/login  + X-XSRF-TOKEN ─────►  contrôle CSRF, limites, mot de passe
   │                        ◄──────────────────  cookie de session dgtt_hub_session
   │                                              (HttpOnly, Secure, SameSite=Lax, chiffré)
   │ GET  /api/…  (cookie envoyé automatiquement)
   │ POST /api/…  + X-XSRF-TOKEN  ──────────────►  contrôle CSRF
```

| Élément | Valeur en production |
|---|---|
| Stockage des sessions | table `sessions` (PostgreSQL), migration additive `2026_11_26_100000` |
| Cookie de session | `HttpOnly`, `Secure`, `SameSite=Lax`, contenu chiffré (`SESSION_ENCRYPT=true`) |
| Durée | `SESSION_LIFETIME` (480 min par défaut, soit une journée de travail) |
| Domaines « SPA » | `SANCTUM_STATEFUL_DOMAINS=<SERVER_HOST>` |
| CSRF | jeton `XSRF-TOKEN` → en-tête `X-XSRF-TOKEN`. Requête refusée (419) sans ce jeton ; le frontend renouvelle le jeton et relance la requête une fois. |
| CORS | origine unique `FRONTEND_URL`, avec identifiants |
| Navigateur | le `localStorage` ne contient que le profil affiché (nom, rôle), revalidé par `/api/auth/me` au chargement et effacé au premier 401 |

**Jetons de secours** : un client qui n'est pas une SPA (script, intégration) reçoit un jeton Sanctum **avec expiration** (même durée que la session), révoqué à la déconnexion. L'écran TV et la borne n'utilisent pas de compte : ils consomment des routes publiques en lecture seule.

Code : [AuthController.php](../../backend/app/Http/Controllers/AuthController.php), [SessionService.php](../../backend/app/Services/SessionService.php), [VerifierCompteActif.php](../../backend/app/Http/Middleware/VerifierCompteActif.php), [bootstrap/app.php](../../backend/bootstrap/app.php), [frontend/src/lib/api.ts](../../frontend/src/lib/api.ts).

## 2. Session unique par agent (règle V1 conservée)

Une nouvelle connexion **révoque toutes les autres sessions et tous les jetons** de l'agent (`SessionService::revoquerTout`). Le premier poste reçoit alors 401 à sa requête suivante (vérifié de bout en bout).

## 3. Révocation

| Événement | Effet |
|---|---|
| Déconnexion | session invalidée, jeton supprimé, cookie régénéré |
| Compte désactivé ou supprimé par l'administrateur | sessions et jetons révoqués immédiatement |
| Changement de rôle ou de mot de passe par l'administrateur | sessions et jetons révoqués (reconnexion obligatoire) |
| Requête d'un compte devenu inactif | rejet (401), révocation, journalisation `auth.compte_inactif_rejete` |
| Expiration | session et jeton expirés au bout de `SESSION_LIFETIME` |

## 4. Protection contre la force brute

| Limite | Seuil | Blocage |
|---|---|---|
| Même compte depuis le même poste (IP) | 5 échecs | 15 minutes |
| Même compte, toutes IP confondues | 10 échecs | 15 minutes |
| Route de connexion (V1) | 12 requêtes par minute et par IP | 1 minute |
| API authentifiée | 600 requêtes par minute | 1 minute |

Un compte bloqué reçoit 429, même avec le bon mot de passe. Le blocage est journalisé (`auth.blocage`). Le compteur est remis à zéro à la connexion réussie.

## 5. Journalisation

| Action | Données enregistrées |
|---|---|
| `auth.connexion` | agent, rôle, IP, navigateur, mode (session / jeton), date |
| `auth.echec_connexion` | **e-mail saisi**, IP, date. **Jamais le mot de passe.** |
| `auth.blocage` | e-mail saisi, IP, durée restante |
| `auth.deconnexion` | agent, IP, date |
| `auth.compte_inactif_rejete` | agent, IP |

## 6. Rôles et contrôle d'accès côté serveur

Les cinq rôles sont conservés. Tous les contrôles sont faits **côté serveur** (middleware `role:` et contrôles dans les contrôleurs) : masquer un menu dans l'interface ne protège rien.

| Ressource | Administrateur | Superviseur | Validateur | Guichetier | Appelant |
|---|:-:|:-:|:-:|:-:|:-:|
| Fiches usagers (lecture, recherche, création) | ✅ | ✅ | ✅ | ✅ | ❌ **(V1.2)** |
| Dossiers (liste, détail, PDF, doublons) | ✅ | ✅ | ✅ | ✅ ses dossiers | ❌ **(V1.2)** |
| File d'appel, appel d'un usager | ✅ | ✅ | ✅ | ✅ | ✅ |
| Validation | ✅ | ✅ | ✅ | ❌ | ❌ |
| Réouverture, remises | selon les règles V1/V1.1 (inchangées) | | | | |
| Pièce justificative (`/reouvertures/{id}/preuve`) | ✅ | ✅ | ✅ | ✅ ses dossiers | ❌ |
| Administration, statistiques, journal | ✅ | ❌ | ❌ | ❌ | ❌ |

**V1.2** : l'appelant n'avait besoin que de la file d'appel, mais il pouvait lire toutes les fiches usagers et tous les dossiers. Ce n'est plus le cas. Les tentatives refusées (401/403) sont journalisées avec le préfixe `acces_refuse:`.

## 7. Paramètres de déploiement

| Variable | Valeur | Rôle |
|---|---|---|
| `SESSION_DRIVER` | `database` | révocation possible côté serveur |
| `SESSION_SECURE_COOKIE` | `true` | cookie envoyé uniquement en HTTPS |
| `SESSION_SAME_SITE` | `lax` | protection CSRF complémentaire |
| `SESSION_ENCRYPT` | `true` | contenu de session chiffré en base |
| `TRUSTED_PROXIES` | réseaux Docker | IP réelle du client (journal, limites) |
| `TRUSTED_HOSTS` | `SERVER_HOST` | refus des en-têtes `Host` falsifiés |

En développement local (HTTP), `backend/.env` garde `SESSION_SECURE_COOKIE=false`.
