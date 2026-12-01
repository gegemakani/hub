# DGTT Hub V1.2 — Borne d'accueil, disponibilité des agents et affectation automatique

## 1. Principes

| Règle métier | Mise en œuvre |
|---|---|
| La borne ne crée **jamais** de dossier officiel | elle crée une **demande préenregistrée** (table `preenregistrements`), objet distinct du dossier |
| Pas de ticket, pas de numéro de passage | aucune référence n'est renvoyée à la borne ; l'identifiant technique (`id`, `reference`) ne sort que vers les agents ; l'écran et la TV identifient l'appel par une clé interne `pre-{id}` jamais affichée |
| Appel par la civilité et le nom | la borne demande Monsieur / Madame ; annonce « Monsieur Jean Dupont, veuillez vous rendre au guichet 3 », répétée deux fois (mécanisme vocal existant) |
| **Connexion ≠ disponibilité** | la connexion (et la reconnexion) place l'agent en CONNECTÉ — NON DISPONIBLE ; seul le bouton « PASSER EN DISPONIBLE » le rend éligible |
| Pas de réactivation automatique | ni à la reconnexion, ni à la reprise de présence, ni à la fin d'un traitement |
| G07 réservé à l'information | `guichets.type = 'information'`, exclu de la rotation ; CAISSE et BIO : `type = 'autre'` |
| Aucune double affectation, aucun double dossier | transactions PostgreSQL + `FOR UPDATE` ; index unique partiel sur l'affectation active ; `preenregistrements.dossier_id` UNIQUE |
| Rien n'est supprimé | historiques en **ajout seul** (déclencheurs PostgreSQL), clôtures par statut |

## 2. Réutilisation de l'existant

| Existant | Réutilisation |
|---|---|
| Comptes, rôles, `utilisateurs.guichet_id` | affectation agent ↔ guichet (aucune nouvelle notion d'agent) |
| Sessions Sanctum (V1.2), session unique | connexion / déconnexion alimentent l'état de disponibilité |
| Table `appels`, événements `TicketCalled` / `TicketRemoved`, canal `queue-display` | l'appel d'une demande crée une ligne `appels` (`preenregistrement_id`) et diffuse `TicketCalled` (champs ajoutés `cle`, `annonce`) : **pas de second système d'appel** |
| `GET /api/display/queue/recent` | complété par les appels de demandes actives du jour |
| Écran web `/display/queue`, application TV | identité par `cle`, annonce par `annonce`, numéro de dossier masqué s'il est vide |
| Formulaire officiel « Nouveau dossier » (fiche usager + dossier) | prérempli depuis la demande ; motif repris dans le champ existant `motif_duplicata` |
| Gestion des guichets, journal d'audit, `XlsxWriter`, dompdf | type de guichet, interventions journalisées, exports Excel/PDF |

## 3. Modèle de données (migration `2026_11_27_100000`, additive et réversible)

| Table | Rôle | Contraintes |
|---|---|---|
| `guichets.type` (colonne) | `enrolement` / `information` / `autre` | défaut `enrolement` ; G07 → information ; CAISSE, BIO → autre |
| `bornes` | bornes enregistrées | `cle_hash` (SHA-256) UNIQUE ; la clé n'est jamais stockée ; révocation par `revoquee_at` |
| `preenregistrements` | demandes de la borne | CHECK sur statut, service/type, motif (« autre » ⇒ précision), `traitee ⇒ dossier_id` ; `dossier_id` UNIQUE ; index statut, guichet, agent, téléphone |
| `preenregistrement_evenements` | historique des statuts | **ajout seul** (déclencheur) |
| `affectations` | affectation initiale et réaffectations | index unique partiel : une seule affectation active (`fin_at IS NULL`) |
| `disponibilites_agents` | état opérationnel courant (en base) | CHECK sur les 5 statuts ; heartbeat `derniere_presence_at` |
| `historique_disponibilites` | chaque changement (ancien, nouveau, guichet, origine, motif, auteur) | **ajout seul** (déclencheur) |
| `rotation_guichets` | pointeur Round-Robin (une ligne `enrolement`) | verrouillé `FOR UPDATE` à chaque affectation |
| `borne_evenements` | demandes d'information (statistiques) | — |
| `appels.preenregistrement_id` | appel avant création du dossier | `dossier_id` devient facultatif ; CHECK : au moins une cible |

Aucune donnée des tables `usagers` / `dossiers` n'est dupliquée : la demande ne contient que ce que l'usager a saisi à la borne ; la fiche usager et le dossier restent constitués au guichet.

## 4. États des agents

| État | Signification | Reçoit des demandes ? |
|---|---|:-:|
| `connecte_non_disponible` | authentifié, sans disponibilité déclarée | non |
| `disponible` | action explicite « PASSER EN DISPONIBLE » | **oui** |
| `occupe` | prise en charge d'un usager (« COMMENCER L'ENRÔLEMENT ») | non |
| `en_pause` | « PASSER EN PAUSE » (ou intervention du superviseur) | non |
| `deconnecte` | déconnexion, session révoquée, ou présence expirée | non |

**Présence technique** : l'espace agent envoie `POST /api/presence` toutes les 30 s (`PRESENCE_HEARTBEAT_SECONDES`). Sans signal depuis 90 s (`PRESENCE_EXPIRATION_SECONDES`), l'agent est **exclu immédiatement** de l'affectation, puis passé en DÉCONNECTÉ par la tâche planifiée `dgtt:presence:expirer` (chaque minute, service `scheduler`). Le heartbeat ne rend jamais disponible ; s'il revient après expiration, l'agent repasse en CONNECTÉ — NON DISPONIBLE.

**Origines tracées** : `agent`, `connexion`, `deconnexion`, `presence_expiree`, `administrateur` (intervention du superviseur, motif obligatoire, journal d'audit, jamais vers DISPONIBLE), `prise_en_charge`, `fin_traitement`.

## 5. Affectation automatique (Round-Robin dynamique)

Un guichet est éligible si un agent : y est affecté ; compte actif et non supprimé ; rôle guichetier ; présence récente (session valide) ; statut **DISPONIBLE** ; aucune demande EN COURS ; guichet actif et de type `enrolement`.

```
Transaction PostgreSQL
  1. SELECT … FROM rotation_guichets WHERE file='enrolement' FOR UPDATE   ← sérialise les affectations
  2. SELECT … FROM preenregistrements WHERE id=? FOR UPDATE               ← statut encore EN_ATTENTE ?
  3. guichets éligibles (lignes disponibilites_agents FOR UPDATE)
  4. premier guichet dont le numéro suit le dernier servi (sinon le premier)
  5. agent le moins chargé du guichet ; affectation + historique + pointeur
```

- **Aucun guichet éligible** : la demande reste EN ATTENTE D'AFFECTATION, le superviseur est alerté (`AlerteSupervision`), et la file est traitée **dès qu'un agent passe DISPONIBLE** (et chaque minute par la tâche planifiée). Une simple connexion ne déclenche rien.
- **Agent en pause ou déconnecté avec des demandes affectées** : les demandes sont **conservées**, marquées « à réaffecter » et signalées au superviseur, qui **maintient** ou **réaffecte** (motif obligatoire, auteur tracé ; l'affectation précédente est clôturée, jamais supprimée).

## 6. Cycle de vie d'une demande

```
EN_ATTENTE_AFFECTATION ──► AFFECTÉE ──► EN_COURS ──► TRAITÉE (dossier officiel créé)
        │                    │  ▲          │   ▲
        │                    ▼  │          ▼   │
        │                  APPELÉE ────────┘ (appel pendant l'enrôlement : reste EN_COURS)
        └──────────────► ANNULÉE / ABANDONNÉE (motif obligatoire, depuis tout état actif)
```

- une demande peut être appelée plusieurs fois (`nb_appels`, `dernier_appel_at`, historique des appels) ; un appel ne crée jamais de dossier ;
- « Libérer » remet une demande EN COURS en AFFECTÉE (usager absent…) ;
- TRAITÉE uniquement lors de la création effective du dossier (`POST /api/dossiers` avec `preenregistrement_id`, dans la même transaction, demande verrouillée) ; une seconde création est refusée (409) ;
- le type du dossier doit correspondre à la demande (422 sinon).

## 7. Temps réel

| Canal | Accès | Événements |
|---|---|---|
| `queue-display` (public) | écrans, TV | `TicketCalled` (`cle`, `nom`, `annonce`, `guichet`), `TicketRemoved` (`cle`) |
| `private-supervision` | superviseur, administrateur | `DisponibiliteModifiee`, `PreenregistrementMisAJour`, `AlerteSupervision` |
| `private-guichet.{id}` | agents du guichet (et superviseurs) | `DisponibiliteModifiee`, `PreenregistrementMisAJour` |

Les événements privés ne transportent **aucune donnée personnelle** (identifiants et statuts) ; les écrans rechargent le détail par l'API, qui contrôle les droits. Autorisation des canaux privés : `POST /api/broadcasting/auth` (session de l'agent). Une panne de Reverb n'empêche aucune opération (`App\Support\Diffusion`) ; filets de sécurité : rafraîchissement 30 s des listes, heartbeat, `display/queue/recent`.

## 8. Droits

| Action | Guichetier | Superviseur / Administrateur | Appelant / Validateur |
|---|---|---|---|
| Voir / prendre en charge / appeler / libérer / clôturer une demande | **son guichet uniquement** | toutes | non (403) |
| Réaffecter, maintenir une affectation | non | oui (motif) | non |
| Disponibilité | la sienne | intervention tracée (pause / non disponible / déconnecté) | — |
| Supervision, tableau de bord, exports | non | oui | non |
| Bornes d'accueil | non | administrateur | non |
