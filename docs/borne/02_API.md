# DGTT Hub V1.2 — Routes API de la borne et de l'accueil

Toutes les autorisations sont vérifiées **côté serveur**.

## Borne (en-tête `X-Borne-Cle`, limite `BORNE_LIMITE_PAR_MINUTE` par borne)

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/borne/configuration` | nom de la borne, délais d'inactivité et de confirmation, guichet d'information |
| POST | `/api/borne/preenregistrements` | crée une demande et l'affecte ; réponse `{ statut: affectee\|en_attente, guichet }` — aucune référence |
| POST | `/api/borne/information` | orientation vers le guichet d'information (événement statistique) |

Validation : civilité `monsieur|madame` ; nom et prénom (lettres) ; téléphone (9 à 20 chiffres) ; adresse ; service `permis|carte_grise` ; type `nouveau|duplicata` ; motif obligatoire pour un duplicata, interdit pour une nouvelle demande ; précision obligatoire pour « autre ».

## Agent connecté (`auth:sanctum`)

| Méthode | Route | Rôle |
|---|---|---|
| POST | `/api/presence` | heartbeat (présence technique ; n'active jamais la disponibilité) |
| GET | `/api/disponibilite` | état courant, guichet, demandes affectées |
| POST | `/api/disponibilite/disponible` | PASSER EN DISPONIBLE (guichet actif requis, aucune demande en cours) |
| POST | `/api/disponibilite/pause` | PASSER EN PAUSE (`motif` facultatif) |
| POST | `/api/disponibilite/terminer` | TERMINER LA DISPONIBILITÉ |

## Demandes préenregistrées (guichetier : son guichet ; superviseur, administrateur : toutes)

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/preenregistrements` | liste ; filtres `statut`, `search` (nom, prénom, téléphone), `guichet_id`, `a_reaffecter` |
| GET | `/api/preenregistrements/{id}` | détail, historique, affectations, **fiches usagers correspondantes** |
| POST | `/api/preenregistrements/{id}/prendre-en-charge` | COMMENCER L'ENRÔLEMENT (agent → OCCUPÉ) |
| POST | `/api/preenregistrements/{id}/appeler` | APPELER (table `appels` + `TicketCalled`) |
| GET | `/api/preenregistrements/{id}/appels` | historique des appels |
| POST | `/api/preenregistrements/{id}/liberer` | rend une demande en cours |
| POST | `/api/preenregistrements/{id}/cloturer` | `statut` annulee\|abandonnee + `motif` |
| POST | `/api/preenregistrements/{id}/reaffecter` | superviseur : `guichet_id` (ou file automatique), `agent_id`, `motif` |
| POST | `/api/preenregistrements/{id}/maintenir` | superviseur : maintien de l'affectation, `motif` |
| POST | `/api/dossiers` | **existant** : `preenregistrement_id` facultatif → liaison unique et passage à TRAITÉE |

## Supervision (superviseur, administrateur)

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/supervision/guichets` | guichets, agents, connexion, disponibilité, dernière activité, compteurs, synthèse |
| POST | `/api/supervision/agents/{id}/statut` | intervention tracée : `en_pause`, `connecte_non_disponible`, `deconnecte` + `motif` |
| GET | `/api/supervision/agents/{id}/historique` | historique des disponibilités |
| GET | `/api/supervision/statistiques` | indicateurs ; filtres `date_debut`, `date_fin`, `service`, `type_demande`, `guichet_id`, `agent_id`, `statut` |
| GET | `/api/supervision/statistiques/export?format=xlsx\|pdf` | exports |

## Administration (administrateur)

| Méthode | Route | Rôle |
|---|---|---|
| GET / POST | `/api/admin/bornes` | liste ; création (la **clé** n'est renvoyée qu'une fois) |
| DELETE | `/api/admin/bornes/{id}` | révocation (historique conservé) |
| PUT | `/api/admin/guichets/{id}` | **existant**, champ `type` ajouté |

## Temps réel

`POST /api/broadcasting/auth` — autorisation des canaux privés `supervision` et `guichet.{id}` (session de l'agent).
