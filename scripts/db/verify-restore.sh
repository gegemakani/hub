#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Vérification de la restaurabilité d'une sauvegarde
# ══════════════════════════════════════════════════════════════════════════════
#
# Restaure la sauvegarde dans une base TEMPORAIRE et ISOLÉE
# (« dgtt_hub_restore_check »), compare le nombre de lignes de chaque table avec
# la base source, puis supprime la base temporaire.
#
# ⚠ La base de production n'est JAMAIS modifiée : le script refuse de
#   s'exécuter si la base temporaire porte le même nom que la base source.
#
# Usage : bash scripts/db/verify-restore.sh backups/dgtt_hub_YYYYMMDD_HHMMSS.dump
# Code retour : 0 si la restauration est complète et cohérente, 1 sinon.
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")/../.."

DUMP="${1:-}"
if [ -z "$DUMP" ] || [ ! -f "$DUMP" ]; then
  echo "Usage : $0 <fichier.dump>" >&2
  exit 1
fi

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
BASE_TEST="dgtt_hub_restore_check"

# ── Garde-fou absolu ─────────────────────────────────────────────────────────
if [ "$BASE_TEST" = "$DB_NAME" ]; then
  echo "❌  La base de vérification ne peut pas être la base source. Abandon." >&2
  exit 1
fi

if [ -n "${DB_CONTAINER:-}" ]; then
  EXEC=(docker exec -i "$DB_CONTAINER")
else
  EXEC=(docker compose exec -T db)
fi

psql_q() { "${EXEC[@]}" psql -U "$DB_USER" -d "$1" -v ON_ERROR_STOP=1 -qtAX -c "$2"; }

nettoyer() {
  psql_q postgres "DROP DATABASE IF EXISTS ${BASE_TEST};" > /dev/null 2>&1 || true
}
trap nettoyer EXIT

echo "==> Création de la base temporaire ${BASE_TEST} …"
psql_q postgres "DROP DATABASE IF EXISTS ${BASE_TEST};" > /dev/null
psql_q postgres "CREATE DATABASE ${BASE_TEST};" > /dev/null

echo "==> Restauration de $DUMP …"
"${EXEC[@]}" pg_restore -U "$DB_USER" -d "$BASE_TEST" --no-owner --no-privileges --exit-on-error < "$DUMP"

echo "==> Comparaison des volumes (source = base actuelle, restaurée = sauvegarde)"
TABLES=$(psql_q "$BASE_TEST" "SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename;")

ECHEC=0
printf "%-28s %12s %12s\n" "TABLE" "SOURCE" "RESTAURÉE"
for t in $TABLES; do
  n_rest=$(psql_q "$BASE_TEST" "SELECT count(*) FROM \"$t\";")
  n_src=$(psql_q "$DB_NAME" "SELECT count(*) FROM \"$t\";" 2>/dev/null || echo "absente")
  printf "%-28s %12s %12s\n" "$t" "$n_src" "$n_rest"
  # La source peut avoir grossi depuis la sauvegarde (activité en cours),
  # mais elle ne doit jamais contenir MOINS de lignes que la sauvegarde.
  if [ "$n_src" != "absente" ] && [ "$n_src" -lt "$n_rest" ]; then
    echo "   ⚠ $t : la source contient moins de lignes que la sauvegarde" >&2
    ECHEC=1
  fi
done

N_TABLES_SRC=$(psql_q "$DB_NAME" "SELECT count(*) FROM pg_tables WHERE schemaname='public';")
N_TABLES_REST=$(echo "$TABLES" | grep -c . || true)
if [ "$N_TABLES_REST" -lt "$N_TABLES_SRC" ]; then
  echo "❌  Tables manquantes dans la sauvegarde ($N_TABLES_REST / $N_TABLES_SRC)." >&2
  ECHEC=1
fi

SEQ=$(psql_q "$BASE_TEST" "SELECT last_value FROM seq_dossier_numero;" 2>/dev/null || echo "?")
echo "Séquence seq_dossier_numero restaurée : $SEQ"

if [ "$ECHEC" -ne 0 ]; then
  echo "❌  Vérification de restauration ÉCHOUÉE." >&2
  exit 1
fi
echo "✅  Sauvegarde restaurable et cohérente ($N_TABLES_REST tables)."
