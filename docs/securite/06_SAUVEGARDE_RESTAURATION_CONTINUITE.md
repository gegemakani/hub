# DGTT Hub V1.2 — Sauvegarde, restauration et continuité d'activité

## 1. Dispositif de sauvegarde

| | Quotidienne | Complète |
|---|---|---|
| Contenu | base PostgreSQL (format `pg_dump -Fc`) + stockage des fichiers (pièces justificatives) | idem + configuration du serveur (`.env`, certificats TLS, version Git) |
| Planification (systemd) | tous les jours à 01:30 | le dimanche à 02:30 |
| Conservation locale | 14 | 8 |
| Copie hors du serveur | oui, vérifiée par SHA-256 après transfert | oui |

Scripts : [scripts/sauvegarde/](../../scripts/sauvegarde/).

### 1.1 Chiffrement

1. Chaque sauvegarde est chiffrée en **AES-256** avec une clé aléatoire **unique**, qui ne passe jamais en ligne de commande.
2. Cette clé, ainsi que l'empreinte SHA-256 de l'archive chiffrée, est chiffrée en **RSA-4096 OAEP (SHA-256)** avec la clé **publique** de la DGTT (fichier `.cle`).
3. Le serveur de production ne détient **que la clé publique** : un vol du serveur ou de ses sauvegardes ne permet pas de les relire.
4. La clé **privée** est détenue par l'administrateur des sauvegardes. Elle est conservée hors ligne, en deux copies et en deux lieux distincts. Elle n'est utilisée que pour vérifier ou restaurer une sauvegarde.

> ⚠ **Perdre la clé privée, c'est perdre toutes les sauvegardes.** La remise des deux copies doit être tracée par un procès-verbal.

### 1.2 Fichiers produits

```
dgtt-hub_quotidienne_20261126_013000.enc             archive chiffrée
dgtt-hub_quotidienne_20261126_013000.cle             clé chiffrée (RSA) + empreinte de l'archive
dgtt-hub_quotidienne_20261126_013000.manifeste.json  inventaire en clair, SANS donnée personnelle
dgtt-hub_quotidienne_20261126_013000.sha256          empreintes des trois fichiers
historique.log            une ligne par sauvegarde (date, type, taille, empreinte, copie distante, statut)
historique-verifications.log
dernier-statut            OK / ECHEC (pour la supervision)
rapports/                 rapports de vérification de restauration (Markdown)
```

Le **manifeste** contient, pour chaque table, le nombre de lignes au début et à la fin du `pg_dump`, ainsi que le nombre de fichiers et de pièces, les empreintes du dump et du stockage, et la dernière migration appliquée.

### 1.3 Alertes

Une alerte est envoyée par `ALERTE_CMD`, qui reçoit le message sur son entrée standard, dans les cas suivants :

- échec d'une étape (base injoignable, archive anormalement petite, archive illisible, clé absente, copie distante en échec, empreinte distante incorrecte…) ;
- échec d'une vérification de restauration ;
- certificat HTTPS impossible à renouveler.

En cas d'échec, **aucun fichier partiel n'est conservé**. L'historique note `ECHEC:<étape>` et `dernier-statut` passe à `ECHEC`.

## 2. Vérification automatique de restauration

`restaurer-verifier.sh` est lancé chaque lundi à 04:00 (`--derniere`), **sur le serveur qui détient la clé privée** (serveur de secours recommandé). Il :

1. contrôle les empreintes et le lien entre la clé et l'archive (une archive substituée est refusée) ;
2. déchiffre la sauvegarde ;
3. la restaure dans un **conteneur PostgreSQL éphémère sans réseau** (`--network none`). La base de production n'est jamais contactée ;
4. contrôle :
   - le volume de chaque table, comparé au manifeste ;
   - **toutes les clés étrangères**, avec recherche de lignes orphelines ;
   - le nombre de fichiers et la présence de **chaque pièce justificative référencée** ;
   - la dernière migration ;
   - la présence de la protection du journal d'audit ;
5. écrit un **rapport Markdown**, puis supprime le conteneur et les fichiers déchiffrés, y compris en cas d'erreur.

Extrait d'un rapport réel (recette du 26/11/2026, copie de test de la base) :

| | Contrôle | Détail |
|---|---|---|
| ✅ | Empreintes SHA-256 | archive, clé et manifeste intacts |
| ✅ | Déchiffrement | AES-256, clé liée à l'archive |
| ✅ | Restauration PostgreSQL | pg_restore sans erreur |
| ✅ | Tables | 15 tables restaurées, volumes conformes au manifeste |
| ✅ | Intégrité relationnelle | 16 clés étrangères contrôlées, aucune ligne orpheline |
| ✅ | Stockage | 3 fichiers restaurés (manifeste : 3) |
| ✅ | Pièces justificatives | 2 pièces référencées, toutes présentes |
| ✅ | Migrations | dernière migration : 2026_11_26_100200_protect_journal_audit |
| ✅ | Journal d'audit | protection en ajout seul restaurée (2 déclencheurs) |

Tests automatisés de la chaîne : `scripts/sauvegarde/tester.sh`, à lancer sur une base de test uniquement. **17/17 réussis** (voir `07_RAPPORT_TESTS_RECETTE.md`).

## 3. Installation sur le serveur

```bash
# Sur un poste d'administration (PAS le serveur) : paire de clés
bash scripts/sauvegarde/generer-cles.sh /media/coffre/dgtt-sauvegarde
#   → copier sauvegarde-publique.pem sur le serveur ; garder sauvegarde-privee.pem hors ligne

# Sur le serveur (application dans /opt/dgtt-hub)
sudo install -d -m 700 /etc/dgtt-hub /var/backups/dgtt-hub
sudo install -m 644 sauvegarde-publique.pem /etc/dgtt-hub/
sudo install -m 600 deploy/sauvegarde.conf.exemple /etc/dgtt-hub/sauvegarde.conf   # puis l'éditer
sudo install -m 600 deploy/tls.conf.exemple        /etc/dgtt-hub/tls.conf          # puis l'éditer
sudo cp deploy/systemd/dgtt-*.service deploy/systemd/dgtt-*.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now dgtt-sauvegarde-quotidienne.timer dgtt-sauvegarde-complete.timer dgtt-certificat.timer

# Premier essai manuel
sudo systemctl start dgtt-sauvegarde-complete.service && cat /var/backups/dgtt-hub/dernier-statut

# Sur le serveur de SECOURS (qui détient la clé privée et reçoit les copies)
sudo systemctl enable --now dgtt-verification-restauration.timer
```

Copie distante par SSH : créer un compte dédié sans privilège sur le serveur distant, avec une clé SSH réservée à cet usage (`SSH_OPTIONS`). Le serveur de production **ne supprime jamais** les copies distantes. Leur rétention est gérée sur le site distant, ce qui protège aussi contre un rançongiciel qui chiffrerait le serveur principal.

## 4. Restauration (sinistre ou bascule)

```bash
# Sur une installation VIDE (serveur de secours) : base démarrée, aucune table
docker compose up -d db
bash scripts/sauvegarde/restaurer.sh /srv/sauvegardes/dgtt-hub_complete_AAAAMMJJ_HHMMSS.enc /chemin/sauvegarde-privee.pem
docker compose up -d
```

`restaurer.sh` **refuse** de s'exécuter si la base cible contient déjà une table ou si le stockage contient déjà un fichier. Il n'utilise ni `--clean` ni `DROP`, et demande de saisir le nom de la base. Les fichiers déchiffrés sont supprimés à la fin.

Pour extraire une sauvegarde sans la restaurer (analyse, récupération d'une pièce) : `scripts/sauvegarde/dechiffrer.sh`. Le dossier de sortie contient alors des données personnelles en clair : il faut le supprimer après usage.

## 5. Étude de continuité d'activité

> **Aucune haute disponibilité n'est revendiquée.** Ce qui suit est une étude et des procédures. Le niveau réellement atteint ne sera connu qu'après un **exercice de bascule réel**, à planifier (§ 5.6).

### 5.1 Objectifs proposés

| Indicateur | Situation V1.1 | V1.2 (livrée) | Cible avec serveur de secours « tiède » |
|---|---|---|---|
| **RPO** (perte de données maximale) | non maîtrisé (sauvegardes manuelles) | **24 h** (sauvegarde quotidienne copiée hors du serveur) | **≤ 15 min** (réplication PostgreSQL en continu + synchronisation des pièces) |
| **RTO** (durée d'interruption) | non maîtrisé | **4 h** estimées (installation de secours + restauration, procédure § 5.4) | **≤ 30 min** (promotion du réplica, bascule de l'adresse) |

Pour réduire le RPO sans serveur tiède, on peut programmer une sauvegarde quotidienne toutes les 4 heures pendant les heures d'ouverture (minuterie systemd supplémentaire). Le RPO passe alors à 4 h.

### 5.2 Architecture cible proposée

```
   Site principal                              Site / salle de secours
 ┌──────────────────────┐   copies chiffrées  ┌──────────────────────────┐
 │ Serveur production   │ ──────────────────► │ Serveur de secours       │
 │ docker compose       │   (rsync/SSH)       │ docker compose installé, │
 │ clé PUBLIQUE         │                     │ arrêté ; clé PRIVÉE ;    │
 │                      │ ─ ─ ─ ─ ─ ─ ─ ─ ─ ► │ vérification hebdomadaire│
 └──────────────────────┘ (option : réplica   └──────────────────────────┘
                           PostgreSQL en continu)
```

- **Niveau 1 (livré)** : secours « froid ». Copies chiffrées hors du serveur, vérifiées chaque semaine. Serveur de secours installé mais arrêté.
- **Niveau 2 (proposé, non réalisé)** : secours « tiède ». Réplication PostgreSQL en continu (`primary_conninfo`) et synchronisation des pièces toutes les 15 minutes.

### 5.3 Rôles et responsabilités

| Rôle | Responsabilités |
|---|---|
| Responsable de l'exploitation (DGTT) | décide de la bascule et du retour, informe les services |
| Administrateur des sauvegardes | détient la clé privée, suit les rapports de vérification, exécute les restaurations |
| Administrateur système | serveurs, réseau, DNS / adresse IP, certificats |
| Référent métier | valide le fonctionnement après bascule (dossiers récents, file d'attente, TV) |
| Équipe de développement | assistance technique, analyse des incidents |

### 5.4 Procédure de bascule (failover)

1. **Constat** de l'indisponibilité, puis décision du responsable de l'exploitation (heure notée).
2. Sur le serveur de secours :
   1. mettre à jour le dépôt sur la **même version** que la production (`version_application` du manifeste) ;
   2. reprendre `.env` et les certificats depuis la dernière sauvegarde complète (`dechiffrer.sh`) ;
   3. `docker compose up -d db`, puis `restaurer.sh <dernière sauvegarde>` ;
   4. `docker compose up -d` et vérifier la santé de la passerelle.
3. **Réseau** : attribuer l'adresse IP du serveur principal au serveur de secours, ou mettre à jour le nom DNS. Les postes, les TV et la borne n'ont alors rien à reconfigurer, et le certificat reste valide pour cette adresse.
4. **Recette rapide** par le référent métier : connexion, consultation d'un dossier récent, appel d'un usager, affichage sur une TV.
5. **Information** des agents sur la perte éventuelle de données depuis la dernière sauvegarde (RPO). Les dossiers concernés sont à ressaisir.

### 5.5 Procédure de retour (failback)

1. Remettre en état le serveur principal, puis l'installer **vide**.
2. Hors des heures d'ouverture : faire une sauvegarde complète du serveur de secours, puis la restaurer sur le serveur principal avec `restaurer.sh`.
3. Rendre l'adresse IP ou le nom DNS au serveur principal, puis arrêter les services du serveur de secours.
4. Recette rapide, puis vérification de restauration de la sauvegarde suivante.

### 5.6 Exercices

| Exercice | Fréquence | Preuve attendue |
|---|---|---|
| Vérification automatique de restauration | hebdomadaire | rapport Markdown ✅ |
| Restauration complète sur le serveur de secours (`restaurer.sh`) | trimestrielle | durée mesurée (RTO réel), procès-verbal |
| Bascule complète avec changement d'adresse | annuelle | procès-verbal, RTO et RPO mesurés |
