#!/bin/bash
# Script de déploiement — DGTT Hub
#
# V1.1 : déploiement CONTRÔLÉ de la base de production
# V1.2 : secrets obligatoires, HTTPS, sauvegarde CHIFFRÉE avant migration,
#        migrations exécutées explicitement (jamais au démarrage des conteneurs)
#
#   1. Contrôle des secrets (.env) et des certificats HTTPS
#   2. Sauvegarde complète (chiffrée si configurée) + vérification de restauration
#   3. Construction des images (la version en place continue de fonctionner)
#   4. Aperçu puis exécution des migrations ADDITIVES (confirmation demandée)
#   5. Démarrage et contrôle de santé
#
# Toute erreur aux étapes 1 à 4 ARRÊTE le déploiement.
# Ce script est lancé par un opérateur : il ne doit jamais être déclenché
# automatiquement en production.
#
# Usage : ./deploy.sh [--oui]     (--oui : pas de question avant les migrations)
set -euo pipefail
cd "$(dirname "$0")"

CONFIRMER=1
[ "${1:-}" = "--oui" ] && CONFIRMER=0

lire() { grep "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'" | tr -d '\r'; }
arreter() { echo "❌  $*" >&2; exit 1; }

# ── 1. Vérifications préalables ───────────────────────────────────────────────
[ -f .env ] || arreter "Fichier .env manquant. Créez-le : cp .env.docker .env  puis remplissez-le."

if grep -q "CHANGEME\|ChangezCe\|ChangezCette" .env; then
  arreter "Le fichier .env contient encore des valeurs par défaut."
fi

# Secrets obligatoires, longueur minimale, valeurs faibles connues refusées
FAIBLES="dgtt@2024 dgtt2026 dgtt-reverb-key dgtt-reverb-secret password secret changeme admin 12345678"
for cle_min in APP_KEY:40 DB_PASSWORD:16 ADMIN_PASSWORD:12 REVERB_APP_ID:6 REVERB_APP_KEY:16 REVERB_APP_SECRET:24 SERVER_HOST:3; do
  cle="${cle_min%%:*}"; min="${cle_min##*:}"; val="$(lire "$cle")"
  [ -n "$val" ] || arreter "$cle est vide dans .env."
  [ "${#val}" -ge "$min" ] || arreter "$cle est trop court (minimum $min caractères)."
  for faible in $FAIBLES; do
    [ "$val" != "$faible" ] || arreter "$cle utilise une valeur par défaut connue : changez-la."
  done
done
[ "$(lire REVERB_APP_KEY)" != "$(lire REVERB_APP_SECRET)" ] || arreter "REVERB_APP_KEY et REVERB_APP_SECRET doivent être différents."

# Port HTTPS public : PUBLIC_HOST doit refléter un port différent de 443
PORT_HTTPS="$(lire HTTPS_PORT)"; PORT_HTTPS="${PORT_HTTPS:-443}"
[[ "$PORT_HTTPS" =~ ^[0-9]+$ ]] || arreter "HTTPS_PORT doit être un numéro de port."
HOTE_PUBLIC="$(lire PUBLIC_HOST)"; HOTE_PUBLIC="${HOTE_PUBLIC:-$(lire SERVER_HOST)}"
if [ "$PORT_HTTPS" != "443" ] && [ "$HOTE_PUBLIC" != "$(lire SERVER_HOST):$PORT_HTTPS" ]; then
  arreter "HTTPS_PORT=$PORT_HTTPS : PUBLIC_HOST doit valoir $(lire SERVER_HOST):$PORT_HTTPS dans .env."
fi

if [ "$(lire AUTO_MIGRATE)" = "true" ]; then
  echo "⚠  AUTO_MIGRATE=true : les migrations s'exécuteraient au démarrage des conteneurs."
  echo "   En production, mettez AUTO_MIGRATE=false (ce script migre après sauvegarde)."
  arreter "AUTO_MIGRATE doit valoir false en production."
fi

# Certificats HTTPS (jamais versionnés)
CERTS=docker/gateway/certs
[ -f "$CERTS/fullchain.pem" ] && [ -f "$CERTS/privkey.pem" ] \
  || arreter "Certificat HTTPS absent ($CERTS/fullchain.pem et privkey.pem). Voir docs/securite/03_HTTPS_WSS.md."
openssl x509 -in "$CERTS/fullchain.pem" -noout -checkend 0 > /dev/null \
  || arreter "Le certificat HTTPS est expiré : scripts/tls/renouveler-certificat.sh"
if ! openssl x509 -in "$CERTS/fullchain.pem" -noout -checkend $((30 * 86400)) > /dev/null; then
  echo "⚠  Le certificat HTTPS expire dans moins de 30 jours."
fi

# ── 2. Protection de la base existante ────────────────────────────────────────
BASE_EXISTANTE=0
if docker compose ps --status running --services 2>/dev/null | grep -qx db; then
  N=$(docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -qtAX -c "SELECT count(*) FROM information_schema.tables WHERE table_schema = '"'"'public'"'"' AND table_name = '"'"'migrations'"'"'"' 2>/dev/null | tr -d '\r' || echo 0)
  [ "${N:-0}" = "1" ] && BASE_EXISTANTE=1
fi
if [ "$BASE_EXISTANTE" -eq 1 ]; then
  CONF_SAUVEGARDE="${DGTT_SAUVEGARDE_CONF:-/etc/dgtt-hub/sauvegarde.conf}"
  if [ -f "$CONF_SAUVEGARDE" ] || [ -n "${CLE_PUBLIQUE:-}" ]; then
    echo "==> Sauvegarde COMPLÈTE CHIFFRÉE avant mise à jour…"
    ARCHIVE=$(bash scripts/sauvegarde/sauvegarder.sh complete)
    echo "✅  Sauvegarde chiffrée : $ARCHIVE"
    if [ -n "${CLE_PRIVEE:-}" ]; then
      echo "==> Vérification de restauration (conteneur isolé)…"
      bash scripts/sauvegarde/restaurer-verifier.sh "$ARCHIVE" --cle-privee "$CLE_PRIVEE"
    else
      echo "   (vérification de restauration : sur le serveur détenant la clé privée,"
      echo "    bash scripts/sauvegarde/restaurer-verifier.sh $ARCHIVE --cle-privee <clé>)"
      echo "==> Contrôle de restaurabilité locale de la base (non chiffrée, supprimée ensuite)…"
      DUMP=$(BACKUP_DIR="$(mktemp -d)" bash scripts/db/backup.sh)
      bash scripts/db/verify-restore.sh "$DUMP"
      rm -rf "$(dirname "$DUMP")"
    fi
  else
    echo "⚠  Sauvegardes chiffrées non configurées (/etc/dgtt-hub/sauvegarde.conf)."
    echo "   Sauvegarde V1.1 NON CHIFFRÉE : à déplacer en lieu sûr après le déploiement."
    DUMP=$(bash scripts/db/backup.sh)
    bash scripts/db/verify-restore.sh "$DUMP"
    echo "✅  Sauvegarde vérifiée : $DUMP"
  fi
  PREMIERE_INSTALLATION=0
else
  echo "==> Aucune base en cours d'exécution : première installation (pas de sauvegarde)."
  PREMIERE_INSTALLATION=1
fi

# ── 3. Construction (sans interrompre la version en place) ────────────────────
echo ""
echo "==> Construction des images…"
docker compose pull db gateway 2>/dev/null || true
docker compose build

# ── 4. Migrations additives, explicites ──────────────────────────────────────
echo ""
echo "==> Démarrage de la base de données…"
docker compose up -d db
for _ in $(seq 1 30); do
  docker compose exec -T db pg_isready -q && break
  sleep 2
done

# Le point d'entrée du backend (cache, seed) est contourné pour cette commande ponctuelle
MIGRER=(docker compose run --rm --no-deps --entrypoint "" backend php artisan)
echo "==> Migrations en attente :"
"${MIGRER[@]}" migrate:status --pending --no-ansi || true

if [ "$CONFIRMER" -eq 1 ] && [ "$PREMIERE_INSTALLATION" -eq 0 ]; then
  read -r -p "Appliquer ces migrations (additives) ? [o/N] " REPONSE
  [ "$REPONSE" = "o" ] || [ "$REPONSE" = "O" ] || arreter "Déploiement interrompu avant migration (aucune modification de la base)."
fi
"${MIGRER[@]}" migrate --force --no-ansi

# ── 5. Démarrage et contrôle ─────────────────────────────────────────────────
echo ""
echo "==> Démarrage des services…"
docker compose up -d

echo "==> Contrôle de santé de la passerelle HTTPS…"
SANTE=""
for _ in $(seq 1 30); do
  SANTE=$(docker inspect -f '{{.State.Health.Status}}' "$(docker compose ps -q gateway)" 2>/dev/null || true)
  [ "$SANTE" = "healthy" ] && break
  sleep 4
done
[ "$SANTE" = "healthy" ] || echo "⚠  Passerelle non « healthy » : docker compose logs gateway backend"

echo ""
echo "==> Pièces justificatives encore sur le disque public (simulation) :"
docker compose exec -T backend php artisan dgtt:preuves:securiser --no-ansi || true

echo ""
echo "✅  Déploiement terminé."
echo "   Application : https://${HOTE_PUBLIC}/"
echo "   Temps réel  : wss://${HOTE_PUBLIC}/app/…"
echo "   Retour arrière : docs/securite/08_GUIDE_DEPLOIEMENT_RETOUR_ARRIERE.md"
