# DGTT Hub V1.2 — Protection des données personnelles

## 1. Données traitées

| Catégorie | Exemples | Emplacement |
|---|---|---|
| Identité des usagers | nom, prénom, date et lieu de naissance, nationalité, adresse, téléphone | table `usagers` |
| Titres | numéros de permis, catégories, cartes grises | `permis`, `permis_categories`, `cartes_grises` |
| Pièces justificatives | images jointes aux réouvertures | stockage **privé** (`storage/app/private/preuves`) |
| Comptes agents | nom, e-mail, rôle, empreinte du mot de passe (bcrypt) | `utilisateurs` |
| Traçabilité | actions, IP, navigateur | `journal_audit` |

## 2. Mesures

### 2.1 Pièces justificatives

- **Avant V1.2** : elles étaient enregistrées sur le disque `public` et accessibles **sans authentification** par une URL prévisible `/storage/preuves/…`.
- **V1.2** :
  - enregistrement sur le disque **privé** ;
  - accès uniquement par `GET /api/dossiers/{dossier}/reouvertures/{id}/preuve`, qui exige une session, un rôle autorisé et la propriété du dossier pour un guichetier ;
  - réponse `Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff` et `Content-Security-Policy: default-src 'none'`, types limités à JPEG/PNG/WebP ;
  - chaque consultation est journalisée ;
  - `/storage/` est en plus bloqué par la passerelle.
- **Pièces existantes** : commande `php artisan dgtt:preuves:securiser`.
  - Par défaut, simple simulation.
  - `--executer` copie chaque pièce vers le disque privé et vérifie son empreinte SHA-256.
  - `--supprimer-originaux` supprime ensuite les originaux publics ; à lancer **après** une sauvegarde vérifiée.
  - Tant qu'une pièce n'est pas migrée, elle reste servie par la route sécurisée (champ `preuve_disque`).

### 2.2 Synthèse vocale

Avant V1.2, `/api/tts` envoyait le texte annoncé, **qui contient le nom de l'usager**, au service Google Translate. Le moteur par défaut est désormais **local** (`espeak-ng` dans l'image du backend, `TTS_FOURNISSEUR=local`) : aucune donnée ne sort du réseau. Google ne peut être réactivé que par un choix explicite (`TTS_FOURNISSEUR=google`), qui doit alors être assumé et documenté. La route est limitée à 30 requêtes par minute et à 300 caractères.

### 2.3 Moindre privilège

- L'appelant n'accède plus aux fiches usagers ni aux dossiers (voir `04_AUTHENTIFICATION_SESSIONS.md` § 6).
- Le guichetier ne voit que ses dossiers et leurs pièces.
- PostgreSQL, Reverb et l'API interne ne sont plus exposés sur le réseau.
- Le serveur de production ne détient que la **clé publique** des sauvegardes : il ne peut pas relire une sauvegarde.

### 2.4 Chiffrement

| Donnée | Protection |
|---|---|
| En transit (navigateurs, TV) | HTTPS / WSS, TLS 1.2 minimum |
| Sessions | contenu chiffré (`SESSION_ENCRYPT`), cookie HttpOnly et Secure |
| Mots de passe | bcrypt (jamais journalisés, jamais renvoyés par l'API) |
| Sauvegardes (base, pièces, configuration) | AES-256, avec une clé unique par sauvegarde, elle-même chiffrée en RSA-4096 OAEP |
| Exports statistiques (Excel / PDF) | générés à la demande, non conservés sur le serveur, accès administrateur journalisé |

> **Limite** : la base PostgreSQL et le volume de stockage ne sont pas chiffrés « au repos » par l'application. Cette protection relève du système, par chiffrement du disque du serveur (LUKS/BitLocker). Elle est **recommandée** et doit être mise en place par l'exploitant. Elle n'est pas réalisée par cette version.

### 2.5 Journal d'audit étendu

| Événement | Rôles concernés |
|---|---|
| Connexions, déconnexions, échecs, blocages | tous |
| Consultation d'une fiche usager, recherche d'usagers, consultation d'un dossier, PDF, doublons, pièce justificative | **tous (V1.2)** |
| Accès refusés (401 / 403) | tous (V1.2) |
| Toute écriture | administrateur (V1.1) |
| Statistiques, exports, consultation du journal | administrateur |

Chaque entrée contient : **agent, rôle, action, cible (type et identifiant), date, IP, navigateur et résultat (code HTTP)**. Les champs sensibles (`password`, `token`, `secret`…) sont masqués avant enregistrement (`JournalAuditService::chargeUtile`).

**Inaltérabilité** : la migration `2026_11_26_100200_protect_journal_audit` installe des déclencheurs PostgreSQL qui refusent `UPDATE`, `DELETE` et `TRUNCATE` sur `journal_audit`. Le journal est en **ajout seul**. Un test automatisé le vérifie, et la vérification de restauration contrôle que la protection est présente dans chaque sauvegarde.

> Un administrateur de la base (superutilisateur PostgreSQL) peut toujours supprimer un déclencheur. Cette protection vise les erreurs et les abus applicatifs, pas un administrateur système malveillant. Contre ce cas, il faut s'appuyer sur la copie distante des sauvegardes, conservée sous une autre responsabilité.

## 3. Politique de conservation

| Donnée | Durée proposée | Mise en œuvre |
|---|---|---|
| Dossiers, usagers, titres, pièces | durée légale applicable aux dossiers administratifs du transport terrestre, **à fixer par la DGTT** | **aucune suppression automatique** (consigne : préserver les données historiques). L'archivage logique (`deleted_at`) existant est conservé. |
| Journal d'audit | 5 ans recommandés | ajout seul ; purge éventuelle uniquement par une procédure manuelle validée (désactivation temporaire et tracée du déclencheur) |
| Sessions | durée de la session | expiration automatique (`SESSION_LIFETIME`) |
| Sauvegardes locales | 14 quotidiennes et 8 complètes | rotation automatique **locale** |
| Sauvegardes distantes | à fixer (12 mois recommandés) | **jamais supprimées automatiquement** par le serveur de production |
| Rapports de vérification | 12 mois | aucune donnée personnelle (volumes uniquement) |

## 4. Points à valider par la DGTT

1. Durée légale de conservation des dossiers et des pièces.
2. Désignation d'un responsable des traitements et d'un administrateur des sauvegardes (détenteur de la clé privée).
3. Chiffrement du disque du serveur de production.
4. Diffusion du certificat de l'autorité interne sur les postes (GPO).
