#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Restauration d'une sauvegarde sur une installation VIDE
# (serveur de secours, reconstruction après sinistre)
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage (depuis le dossier de l'application, conteneur db démarré, base vide) :
#   bash scripts/sauvegarde/restaurer.sh <sauvegarde.enc> <clé_privée.pem>
#
# GARDE-FOUS :
#   - refuse si la base cible contient déjà la moindre table : ce script
#     n'écrase JAMAIS une base existante (aucun --clean, aucun DROP) ;
#   - refuse si le stockage cible contient déjà des fichiers ;
#   - demande une confirmation explicite (saisie du nom de la base).
#
# Après restauration : démarrer les services (docker compose up -d), puis
# vérifier l'application (voir docs/securite/06_SAUVEGARDE_RESTAURATION_CONTINUITE.md).
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=commun.sh
. "$ICI/commun.sh"

ARCHIVE="${1:?Usage : $0 <sauvegarde.enc> <clé_privée.pem>}"
CLE="${2:?clé privée requise}"
PROJET_DIR="${PROJET_DIR:-$(pwd)}"
DB_USER="$(lire_env_projet DB_USERNAME dgtt)"
DB_NAME="$(lire_env_projet DB_DATABASE dgtt_hub)"
COMPOSE=(docker compose --project-directory "$PROJET_DIR")
# Conteneur ponctuel monté sur le volume de stockage, sans le point d'entrée (pas de seed)
STOCKAGE=("${COMPOSE[@]}" run --rm -T --no-deps --entrypoint "" backend)

psql_q() { "${COMPOSE[@]}" exec -T db psql -U "$DB_USER" -d "$DB_NAME" -v ON_ERROR_STOP=1 -qtAX -c "$1" < /dev/null | tr -d '\r'; }

# ── Garde-fous ───────────────────────────────────────────────────────────────
NB_TABLES="$(psql_q "SELECT count(*) FROM information_schema.tables WHERE table_schema='public'")" \
  || { echo "❌  Base $DB_NAME injoignable (docker compose up -d db)." >&2; exit 1; }
if [ "$NB_TABLES" -ne 0 ]; then
  echo "❌  La base $DB_NAME contient déjà $NB_TABLES table(s) : restauration REFUSÉE." >&2
  echo "    Ce script ne restaure que sur une installation vide (serveur de secours)." >&2
  exit 1
fi
NB_FICHIERS="$("${STOCKAGE[@]}" sh -c 'find /var/www/html/storage/app -type f | wc -l' < /dev/null | tr -d '\r ')"
if [ "$NB_FICHIERS" -ne 0 ]; then
  echo "❌  Le stockage cible contient déjà $NB_FICHIERS fichier(s) : restauration REFUSÉE." >&2
  exit 1
fi

if [ "${CONFIRMATION:-}" != "$DB_NAME" ]; then
  read -r -p "Restaurer $(basename "$ARCHIVE") dans la base VIDE « $DB_NAME » ? Saisir le nom de la base : " CONFIRMATION
  [ "$CONFIRMATION" = "$DB_NAME" ] || { echo "Abandon." >&2; exit 1; }
fi

# ── Déchiffrement contrôlé ───────────────────────────────────────────────────
umask 077
TRAVAIL="$(mktemp -d "$PROJET_DIR/.restauration.XXXXXX")"
trap 'rm -rf "$TRAVAIL"' EXIT
rmdir "$TRAVAIL" && bash "$ICI/dechiffrer.sh" "$ARCHIVE" "$CLE" "$TRAVAIL"

# ── Restauration ─────────────────────────────────────────────────────────────
journaliser "Restauration de la base…"
"${COMPOSE[@]}" exec -T db pg_restore -U "$DB_USER" -d "$DB_NAME" --no-owner --no-privileges --exit-on-error \
  < "$TRAVAIL/base.dump"

journaliser "Restauration des fichiers (pièces justificatives)…"
"${STOCKAGE[@]}" sh -c 'tar -C /var/www/html/storage/app -xf - && chown -R www-data:www-data /var/www/html/storage/app' < "$TRAVAIL/stockage.tar"

# ── Contrôle immédiat ────────────────────────────────────────────────────────
echo "Volumes restaurés (à comparer au manifeste $(basename "${ARCHIVE%.enc}").manifeste.json) :"
psql_q "SELECT 'dossiers=' || count(*) FROM dossiers UNION ALL SELECT 'usagers=' || count(*) FROM usagers UNION ALL SELECT 'journal_audit=' || count(*) FROM journal_audit"
echo "Dernière migration : $(psql_q "SELECT migration FROM migrations ORDER BY id DESC LIMIT 1")"
[ -d "$TRAVAIL/configuration" ] && echo "ℹ  La sauvegarde contient la configuration d'origine (.env, certificats) : à reprendre manuellement si nécessaire."
journaliser "✅ Restauration terminée. Démarrer les services : docker compose up -d"
