#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Sauvegarde complète de la base PostgreSQL
# ══════════════════════════════════════════════════════════════════════════════
#
# Opération en LECTURE SEULE sur la base : pg_dump ne modifie aucune donnée.
# Utilise le pg_dump du conteneur `db` (même version que le serveur).
#
# Usage :
#   bash scripts/db/backup.sh              # écrit dans ./backups/
#   BACKUP_DIR=/srv/sauvegardes bash scripts/db/backup.sh
#
# Variables (lues dans .env si absentes de l'environnement) :
#   DB_USERNAME, DB_DATABASE
#   DB_CONTAINER : nom d'un conteneur PostgreSQL à utiliser à la place du
#                  service docker compose `db` (tests).
#
# Sortie : chemin du fichier .dump créé (format custom pg_dump, compressé)
#          + fichier .sha256 d'intégrité.
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")/../.."

lire_env() {
  local cle="$1" defaut="$2"
  if [ -n "${!cle:-}" ]; then echo "${!cle}"; return; fi
  if [ -f .env ] && grep -q "^${cle}=" .env; then
    grep "^${cle}=" .env | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'"
    return
  fi
  echo "$defaut"
}

DB_USER="$(lire_env DB_USERNAME dgtt)"
DB_NAME="$(lire_env DB_DATABASE dgtt_hub)"
BACKUP_DIR="${BACKUP_DIR:-backups}"

if [ -n "${DB_CONTAINER:-}" ]; then
  PSQL_EXEC=(docker exec -i "$DB_CONTAINER")
else
  PSQL_EXEC=(docker compose exec -T db)
fi

mkdir -p "$BACKUP_DIR"
HORODATAGE="$(date +%Y%m%d_%H%M%S)"
FICHIER="$BACKUP_DIR/${DB_NAME}_${HORODATAGE}.dump"

echo "==> Sauvegarde de la base « $DB_NAME » …" >&2
"${PSQL_EXEC[@]}" pg_dump -U "$DB_USER" -d "$DB_NAME" -Fc --no-owner --no-privileges > "$FICHIER.partiel"

# Contrôle : l'archive doit être lisible et non vide
TAILLE=$(wc -c < "$FICHIER.partiel" | tr -d ' ')
if [ "$TAILLE" -lt 1024 ]; then
  echo "❌  Sauvegarde anormalement petite ($TAILLE octets). Abandon." >&2
  rm -f "$FICHIER.partiel"
  exit 1
fi
if ! "${PSQL_EXEC[@]}" pg_restore --list < "$FICHIER.partiel" > /dev/null; then
  echo "❌  Archive illisible par pg_restore. Abandon." >&2
  rm -f "$FICHIER.partiel"
  exit 1
fi

mv "$FICHIER.partiel" "$FICHIER"
if command -v sha256sum > /dev/null; then
  sha256sum "$FICHIER" > "$FICHIER.sha256"
fi

echo "✅  Sauvegarde créée : $FICHIER ($TAILLE octets)" >&2
echo "$FICHIER"
