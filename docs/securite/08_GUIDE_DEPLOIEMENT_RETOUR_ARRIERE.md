# DGTT Hub V1.2 — Guide de déploiement, migrations et retour arrière

> **Règle** : la branche `security-kiosk-v1.2` n'est ni fusionnée dans `main` ni déployée sans **validation humaine explicite**. La V1.1 reste la version de référence jusqu'à cette validation.

## 1. Prérequis

| Élément | Détail |
|---|---|
| Serveur | Linux (Ubuntu 22.04/24.04 ou Debian 12), Docker Engine 24 ou plus, Docker Compose v2.24 ou plus |
| Réseau | ports **80 et 443** ouverts vers le serveur ; 3097, 8000 et 8080 ne sont plus utilisés |
| Certificat | `docker/gateway/certs/fullchain.pem` et `privkey.pem` (voir `03_HTTPS_WSS.md` § 4) |
| Secrets | `.env` complet (modèle `.env.docker`) ; `deploy.sh` refuse les valeurs vides, trop courtes ou connues |
| Sauvegardes | `/etc/dgtt-hub/sauvegarde.conf` et clé publique installés (voir `06_SAUVEGARDE_RESTAURATION_CONTINUITE.md` § 3) |
| Postes agents | certificat de l'autorité interne installé (si autorité interne) |
| TV | APK V1.2 compilé avec l'adresse HTTPS et, si besoin, l'autorité interne |

## 2. Migrations V1.2

Les trois migrations de la V1.2 sont toutes **additives** et **réversibles** (`down()` fourni) :

| Migration | Effet | Données existantes |
|---|---|---|
| `2026_11_26_100000_create_sessions_table` | crée la table `sessions` (si absente) | aucune modification |
| `2026_11_26_100100_add_preuve_disque_to_reouvertures` | ajoute la colonne `preuve_disque`, nullable | inchangées (`NULL` = pièce sur l'ancien disque public, toujours lisible) |
| `2026_11_26_100200_protect_journal_audit` | déclencheurs refusant `UPDATE`, `DELETE` et `TRUNCATE` sur `journal_audit` | inchangées |

Garanties :

- `AUTO_MIGRATE=false` par défaut (compose, entrypoint, `.env.docker`). `deploy.sh` refuse `true`. **Aucune migration ne s'exécute au démarrage des conteneurs.**
- Les migrations sont lancées par `deploy.sh`, **après** une sauvegarde complète chiffrée, avec un aperçu (`migrate:status --pending`) et une confirmation.
- `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` et `db:wipe` restent **interdits en production** (`DB::prohibitDestructiveCommands`, V1.1).
- Toutes les migrations ont été appliquées puis testées sur une **copie** de la base, jamais sur la production.

## 3. Déploiement

```bash
cd /opt/dgtt-hub
git fetch origin
git checkout security-kiosk-v1.2          # uniquement après validation
cp .env.docker .env                       # première installation : remplir TOUS les secrets
#   APP_KEY : docker compose run --rm --no-deps --entrypoint "" backend php artisan key:generate --show
#   autres  : openssl rand -hex 16
# Certificat : scripts/tls/emettre-certificat.sh (autorité interne) ou scripts/tls/letsencrypt.sh
./deploy.sh
```

`deploy.sh` enchaîne les étapes suivantes et **s'arrête à la première erreur** :

1. contrôle des secrets, de `AUTO_MIGRATE` et du certificat (présent, non expiré, alerte à 30 jours) ;
2. si une base est en service : **sauvegarde complète chiffrée**, puis vérification de restauration (ou, sans clé privée sur le serveur, contrôle de restaurabilité de la base dans une base temporaire) ;
3. construction des images, pendant que la version en place continue de fonctionner ;
4. démarrage de la base, aperçu des migrations, confirmation, migrations additives ;
5. démarrage des services, contrôle de santé de la passerelle HTTPS, liste des pièces encore sur le disque public.

### 3.1 Après le premier déploiement V1.2

```bash
# Pièces justificatives existantes → stockage privé
docker compose exec backend php artisan dgtt:preuves:securiser              # simulation
docker compose exec backend php artisan dgtt:preuves:securiser --executer   # copie + vérification SHA-256
# Après une sauvegarde complète vérifiée seulement :
docker compose exec backend php artisan dgtt:preuves:securiser --executer --supprimer-originaux
```

Puis :

- activer les minuteries systemd (sauvegardes et certificat) ;
- installer l'APK TV V1.2 ;
- diffuser le certificat de l'autorité interne sur les postes.

### 3.2 Contrôles après déploiement

| Contrôle | Commande ou action | Attendu |
|---|---|---|
| Redirection HTTP | `curl -I http://<hôte>/` | `301` vers `https://` |
| TLS | `openssl s_client -connect <hôte>:443 -tls1_1` | refusé |
| En-têtes | `curl -sI https://<hôte>/login` | HSTS, CSP, X-Frame-Options… |
| Connexion | navigateur | cookie `dgtt_hub_session` HttpOnly et Secure ; aucun jeton dans le stockage local |
| Temps réel | appel d'un usager | affichage sur la TV et sur `/display/queue` |
| Journal | Administration → Journal | `auth.connexion` présent |
| Sauvegarde | `systemctl start dgtt-sauvegarde-quotidienne` | `dernier-statut` = OK |

## 4. Retour arrière (rollback)

### 4.1 Retour au code V1.1, en conservant la base (cas normal)

Les migrations V1.2 étant additives, **la V1.1 fonctionne sur une base migrée en V1.2** : la table `sessions` et la colonne `preuve_disque` sont ignorées, et la V1.1 n'écrit jamais en `UPDATE` ni en `DELETE` dans `journal_audit`. **Aucune annulation de migration n'est nécessaire**, et c'est voulu.

```bash
cd /opt/dgtt-hub
bash scripts/sauvegarde/sauvegarder.sh complete      # état avant retour arrière
docker compose down                                  # arrêt V1.2 (volumes conservés)
git checkout v1.1                                    # code V1.1 (docker-compose V1.1)
cp /chemin/env-v1.1-sauvegarde .env                  # .env V1.1 (ports HTTP 3097/8000/8080)
docker compose up -d --build
```

Conséquences à connaître :

| Point | Effet du retour en V1.1 |
|---|---|
| Accès | retour en **HTTP** sur les ports 3097, 8000 et 8080 (les correctifs de sécurité V1.2 sont perdus) |
| Pièces déposées sous V1.2 | stockées sur le disque privé : fichiers **conservés**, mais non affichables par la V1.1. Pour les rendre visibles : `docker compose exec backend sh -c 'cp -rn storage/app/private/preuves storage/app/public/'` |
| TV | réinstaller l'APK 1.0.0, ou recompiler l'APK avec `-Pdgtt.allowCleartext=true` et l'adresse HTTP |
| Sessions | les agents se reconnectent (jeton V1.1) |
| Dépendances | Next 14 et Laravel 11 reviennent, avec leurs vulnérabilités (voir `02_VULNERABILITES.md`) |

### 4.2 Base endommagée pendant le déploiement

1. **Ne rien supprimer.** Arrêter les services : `docker compose stop`.
2. Préparer une **installation vide**, sur le serveur de secours ou avec un nouveau volume, sans jamais écraser le volume d'origine, qui est conservé pour expertise.
3. Restaurer la sauvegarde faite par `deploy.sh` juste avant la migration : `scripts/sauvegarde/restaurer.sh <archive> <clé privée>`.
4. Redémarrer en V1.1 (§ 4.1) ou en V1.2.

### 4.3 Annulation d'une migration V1.2 (exceptionnel, non recommandé)

Les `down()` existent, mais `migrate:rollback` est bloqué en production. Si l'annulation est vraiment nécessaire, elle se fait sur décision écrite, après sauvegarde vérifiée, en exécutant la commande SQL équivalente au `down()` concerné dans une transaction, et en la journalisant.

## 5. Interdits

- Aucun déploiement automatique en production, aucune fusion automatique dans `main`.
- Jamais de `migrate:fresh`, `migrate:refresh`, `migrate:reset` ni `db:wipe` en production.
- Ne jamais versionner `.env`, les clés, les certificats privés, les sauvegardes ou des données personnelles. Le `.gitignore` V1.2 les exclut.
- Ne jamais désactiver la vérification des certificats (navigateur, TV, scripts) pour « faire marcher » une connexion. Corriger le certificat à la place.
