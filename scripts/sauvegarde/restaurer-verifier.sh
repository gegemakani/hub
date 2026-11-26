#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Vérification automatique de restauration d'une sauvegarde
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage :
#   bash scripts/sauvegarde/restaurer-verifier.sh <sauvegarde.enc> [--cle-privee <pem>] [--rapport <dossier>]
#   bash scripts/sauvegarde/restaurer-verifier.sh --derniere      (dernière sauvegarde du dossier)
#
# Étapes :
#   1. contrôle des empreintes SHA-256 et du lien clé ↔ archive ;
#   2. déchiffrement (clé PRIVÉE, à conserver hors du serveur de production) ;
#   3. restauration dans une base TEMPORAIRE, dans un conteneur PostgreSQL
#      ÉPHÉMÈRE sans réseau (--network none) : la base de production n'est
#      jamais touchée, ni même contactée ;
#   4. contrôles : volumes par table (comparés au manifeste), intégrité
#      relationnelle (toutes les clés étrangères, lignes orphelines),
#      présence des pièces justificatives référencées, fichiers du stockage,
#      dernière migration ;
#   5. rapport Markdown horodaté, puis suppression du conteneur et des fichiers
#      déchiffrés (y compris en cas d'erreur).
#
# Code retour : 0 = sauvegarde restaurable et cohérente ; 1 = échec (alerte).
# ══════════════════════════════════════════════════════════════════════════════
set -Euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=commun.sh
. "$ICI/commun.sh"
charger_configuration

DOSSIER="${DOSSIER_SAUVEGARDES:-/var/backups/dgtt-hub}"
CLE_PRIVEE="${CLE_PRIVEE:-}"
RAPPORTS="${DOSSIER_RAPPORTS:-$DOSSIER/rapports}"
IMAGE_PG="${IMAGE_POSTGRES:-postgres:16-alpine}"
ARCHIVE=""

while [ $# -gt 0 ]; do
  case "$1" in
    --cle-privee) CLE_PRIVEE="$2"; shift 2 ;;
    --rapport)    RAPPORTS="$2"; shift 2 ;;
    --derniere)   ARCHIVE="$(ls -1t "$DOSSIER"/dgtt-hub_*.enc 2>/dev/null | head -1)"; shift ;;
    *)            ARCHIVE="$1"; shift ;;
  esac
done

[ -n "$ARCHIVE" ] && [ -f "$ARCHIVE" ] || { echo "Usage : $0 <sauvegarde.enc>|--derniere [--cle-privee <pem>]" >&2; exit 2; }
[ -n "$CLE_PRIVEE" ] && [ -f "$CLE_PRIVEE" ] || { echo "Clé privée introuvable (--cle-privee ou CLE_PRIVEE)" >&2; exit 2; }

BASE_ARCHIVE="${ARCHIVE%.enc}"
NOM="$(basename "$BASE_ARCHIVE")"
DOSSIER_ARCHIVE="$(cd "$(dirname "$ARCHIVE")" && pwd)"
HORO="$(date +%Y%m%d_%H%M%S)"
CONTENEUR="dgtt-verif-restauration-$HORO"
BASE_VERIF="dgtt_hub_verif"

umask 077
mkdir -p "$RAPPORTS"
TRAVAIL="$(mktemp -d "$DOSSIER_ARCHIVE/.verif.XXXXXX")"
RAPPORT="$RAPPORTS/verification_${NOM}_${HORO}.md"
ECHECS=0
CONTROLES=()

nettoyer() {
  docker rm -f "$CONTENEUR" > /dev/null 2>&1 || true
  rm -rf "$TRAVAIL"
}
trap nettoyer EXIT

ok()   { CONTROLES+=("| ✅ | $1 | $2 |"); journaliser "OK    $1 — $2"; }
ko()   { CONTROLES+=("| ❌ | $1 | $2 |"); journaliser "ÉCHEC $1 — $2"; ECHECS=$((ECHECS + 1)); }
fatal() { ko "$1" "$2"; ecrire_rapport; alerter "Vérification de restauration ÉCHOUÉE pour $NOM ($1)"; exit 1; }

DEBUT=$(date +%s)
TABLEAU_TABLES=""
ORPHELINS_DETAIL=""

ecrire_rapport() {
  local duree=$(( $(date +%s) - DEBUT ))
  {
    echo "# Rapport de vérification de restauration — DGTT Hub"
    echo
    echo "| | |"
    echo "|---|---|"
    echo "| Sauvegarde | \`$NOM\` |"
    echo "| Date de la vérification | $(horodater) |"
    echo "| Serveur de vérification | $(hostname) |"
    echo "| Environnement | conteneur éphémère \`$IMAGE_PG\` sans réseau, base \`$BASE_VERIF\` |"
    echo "| Durée | ${duree} s |"
    echo "| **Résultat** | $([ "$ECHECS" -eq 0 ] && echo '**✅ RESTAURABLE ET COHÉRENTE**' || echo "**❌ ÉCHEC ($ECHECS contrôle(s))**") |"
    echo
    echo "## Contrôles"
    echo
    echo "| | Contrôle | Détail |"
    echo "|---|---|---|"
    printf '%s\n' "${CONTROLES[@]}"
    if [ -n "$TABLEAU_TABLES" ]; then
      echo
      echo "## Volumes par table"
      echo
      echo "| Table | Manifeste (avant → après) | Restaurée | |"
      echo "|---|---:|---:|---|"
      printf '%b' "$TABLEAU_TABLES"
    fi
    if [ -n "$ORPHELINS_DETAIL" ]; then
      echo
      echo "## Intégrité relationnelle (clés étrangères)"
      echo
      echo "| Relation | Lignes orphelines |"
      echo "|---|---:|"
      printf '%b' "$ORPHELINS_DETAIL"
    fi
    echo
    echo "_Le conteneur de vérification et les fichiers déchiffrés ont été supprimés à la fin de la vérification._"
  } > "$RAPPORT"
  echo "$(horodater)|$NOM|$([ "$ECHECS" -eq 0 ] && echo OK || echo "ECHEC:$ECHECS")|$RAPPORT" >> "$DOSSIER_ARCHIVE/historique-verifications.log"
}

journaliser "Vérification de $NOM"

# ── 1. Empreintes ────────────────────────────────────────────────────────────
for f in "$BASE_ARCHIVE".{enc,cle,manifeste.json,sha256}; do
  [ -f "$f" ] || fatal "Fichiers" "fichier manquant : $(basename "$f")"
done
while read -r somme fichier; do
  [ "$(sha256_fichier "$DOSSIER_ARCHIVE/$fichier")" = "$somme" ] || fatal "Empreintes SHA-256" "$fichier altéré"
done < "$BASE_ARCHIVE.sha256"
ok "Empreintes SHA-256" "archive, clé et manifeste intacts"

# ── 2. Déchiffrement ─────────────────────────────────────────────────────────
openssl pkeyutl -decrypt -inkey "$CLE_PRIVEE" \
  -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 \
  -in "$BASE_ARCHIVE.cle" -out "$TRAVAIL/enveloppe" 2>/dev/null \
  || fatal "Déchiffrement de la clé" "clé privée incorrecte ou enveloppe corrompue"
head -1 "$TRAVAIL/enveloppe" | tr -d '\n' > "$TRAVAIL/secret"
EMPREINTE_ATTENDUE="$(sed -n 2p "$TRAVAIL/enveloppe" | tr -d '\r\n')"
[ "$(sha256_fichier "$ARCHIVE")" = "$EMPREINTE_ATTENDUE" ] || fatal "Lien clé ↔ archive" "la clé ne correspond pas à cette archive"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -pass stdin \
  -in "$ARCHIVE" -out "$TRAVAIL/contenu.tar" < "$TRAVAIL/secret" 2>/dev/null || fatal "Déchiffrement" "échec du déchiffrement AES-256"
rm -f "$TRAVAIL/secret" "$TRAVAIL/enveloppe"
tar -C "$TRAVAIL" -xf "$TRAVAIL/contenu.tar" && rm -f "$TRAVAIL/contenu.tar"
ok "Déchiffrement" "AES-256, clé liée à l'archive"

MANIFESTE="$TRAVAIL/manifeste.json"
cmp -s "$MANIFESTE" "$BASE_ARCHIVE.manifeste.json" || fatal "Manifeste" "le manifeste en clair diffère du manifeste chiffré"
champ() { sed -n "s/^  \"$1\": \"\{0,1\}\([^\",]*\)\"\{0,1\},\{0,1\}$/\1/p" "$MANIFESTE" | head -1; }
[ "$(sha256_fichier "$TRAVAIL/base.dump")" = "$(champ base_dump_sha256)" ] || fatal "Empreinte base.dump" "différente du manifeste"
[ "$(sha256_fichier "$TRAVAIL/stockage.tar")" = "$(champ stockage_tar_sha256)" ] || fatal "Empreinte stockage.tar" "différente du manifeste"
ok "Contenu" "base.dump et stockage.tar conformes au manifeste (type $(champ type), $(champ date))"

# ── 3. Restauration dans un conteneur éphémère isolé ─────────────────────────
MDP="$(openssl rand -hex 16)"
docker run -d --name "$CONTENEUR" --network none \
  -e POSTGRES_USER=verif -e POSTGRES_PASSWORD="$MDP" -e POSTGRES_DB="$BASE_VERIF" \
  "$IMAGE_PG" > /dev/null || fatal "Conteneur de vérification" "démarrage impossible ($IMAGE_PG)"
for _ in $(seq 1 60); do
  docker exec "$CONTENEUR" pg_isready -U verif -d "$BASE_VERIF" > /dev/null 2>&1 && break
  sleep 1
done
sleep 2
docker exec "$CONTENEUR" pg_isready -U verif -d "$BASE_VERIF" > /dev/null 2>&1 || fatal "Conteneur de vérification" "PostgreSQL ne répond pas"

psql_v() { docker exec "$CONTENEUR" psql -U verif -d "$BASE_VERIF" -v ON_ERROR_STOP=1 -qtAX -c "$1" | tr -d '\r'; }

if docker exec -i "$CONTENEUR" pg_restore -U verif -d "$BASE_VERIF" --no-owner --no-privileges --exit-on-error \
     < "$TRAVAIL/base.dump" 2> "$TRAVAIL/restauration.err"; then
  ok "Restauration PostgreSQL" "pg_restore sans erreur (contraintes et clés étrangères recréées et validées)"
else
  fatal "Restauration PostgreSQL" "$(head -3 "$TRAVAIL/restauration.err" | tr '\n|' ' /')"
fi

# ── 4a. Volumes par table ────────────────────────────────────────────────────
NB_TABLES=0
while IFS='|' read -r table avant apres; do
  [ -n "$table" ] || continue
  NB_TABLES=$((NB_TABLES + 1))
  n="$(psql_v "SELECT count(*) FROM \"$table\"")"
  min=$(( avant < apres ? avant : apres )); max=$(( avant > apres ? avant : apres ))
  if [ -n "$n" ] && [ "$n" -ge "$min" ] && [ "$n" -le "$max" ]; then
    TABLEAU_TABLES+="| $table | $avant → $apres | $n | ✅ |\n"
  else
    TABLEAU_TABLES+="| $table | $avant → $apres | ${n:-absente} | ❌ |\n"
    ko "Volume $table" "restauré ${n:-absente}, attendu entre $min et $max"
  fi
done < <(sed -n 's/^    "\([^"]*\)": { "avant": \([0-9]*\), "apres": \([0-9]*\) },\{0,1\}$/\1|\2|\3/p' "$MANIFESTE")
[ "$NB_TABLES" -gt 0 ] || fatal "Volumes" "aucune table dans le manifeste"
NB_REST="$(psql_v "SELECT count(*) FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE'")"
[ "$NB_REST" -eq "$NB_TABLES" ] && ok "Tables" "$NB_REST tables restaurées, volumes conformes au manifeste" \
                              || ko "Tables" "$NB_REST restaurées pour $NB_TABLES attendues"

# ── 4b. Intégrité relationnelle : toutes les clés étrangères ────────────────
REQ_FK="SELECT c.conrelid::regclass || '|' || a.attname || '|' || c.confrelid::regclass || '|' || af.attname
  FROM pg_constraint c
  JOIN pg_attribute a  ON a.attrelid = c.conrelid  AND a.attnum  = c.conkey[1]
  JOIN pg_attribute af ON af.attrelid = c.confrelid AND af.attnum = c.confkey[1]
  WHERE c.contype = 'f' AND array_length(c.conkey, 1) = 1 ORDER BY 1"
NB_FK=0; NB_ORPH=0
while IFS='|' read -r enfant col parent pcol; do
  [ -n "$enfant" ] || continue
  NB_FK=$((NB_FK + 1))
  o="$(psql_v "SELECT count(*) FROM $enfant e WHERE e.\"$col\" IS NOT NULL AND NOT EXISTS (SELECT 1 FROM $parent p WHERE p.\"$pcol\" = e.\"$col\")")"
  ORPHELINS_DETAIL+="| $enfant.$col → $parent.$pcol | $o |\n"
  [ "$o" -eq 0 ] || NB_ORPH=$((NB_ORPH + o))
done < <(psql_v "$REQ_FK")
[ "$NB_ORPH" -eq 0 ] && ok "Intégrité relationnelle" "$NB_FK clés étrangères contrôlées, aucune ligne orpheline" \
                     || ko "Intégrité relationnelle" "$NB_ORPH ligne(s) orpheline(s)"

# ── 4c. Stockage et pièces justificatives ────────────────────────────────────
mkdir -p "$TRAVAIL/stockage"
tar -C "$TRAVAIL/stockage" -xf "$TRAVAIL/stockage.tar"
NB_FICHIERS="$(find "$TRAVAIL/stockage" -type f | wc -l | tr -d ' ')"
ATTENDU="$(sed -n 's/.*"stockage": { "fichiers": \([0-9]*\),.*/\1/p' "$MANIFESTE")"
[ "$NB_FICHIERS" = "$ATTENDU" ] && ok "Stockage" "$NB_FICHIERS fichiers restaurés (manifeste : $ATTENDU)" \
                                || ko "Stockage" "$NB_FICHIERS fichiers restaurés, $ATTENDU attendus"

MANQUANTES=0; REFERENCEES=0
while IFS='|' read -r chemin disque; do
  [ -n "$chemin" ] || continue
  REFERENCEES=$((REFERENCEES + 1))
  racine=$([ "$disque" = "local" ] && echo private || echo public)
  [ -f "$TRAVAIL/stockage/$racine/$chemin" ] || MANQUANTES=$((MANQUANTES + 1))
done < <(psql_v "SELECT preuve_image || '|' || coalesce(preuve_disque, 'public') FROM reouvertures WHERE preuve_image IS NOT NULL" 2>/dev/null || true)
[ "$MANQUANTES" -eq 0 ] && ok "Pièces justificatives" "$REFERENCEES pièce(s) référencée(s), toutes présentes" \
                        || ko "Pièces justificatives" "$MANQUANTES pièce(s) sur $REFERENCEES absente(s) du stockage"

# ── 4d. Schéma ───────────────────────────────────────────────────────────────
MIG="$(psql_v "SELECT migration FROM migrations ORDER BY id DESC LIMIT 1")"
[ "$MIG" = "$(champ derniere_migration)" ] && ok "Migrations" "dernière migration : $MIG" \
                                          || ko "Migrations" "restaurée $MIG, manifeste $(champ derniere_migration)"
TRIG="$(psql_v "SELECT count(*) FROM pg_trigger WHERE tgname LIKE 'journal_audit_protection%'" 2>/dev/null || echo 0)"
[ "$TRIG" -ge 2 ] && ok "Journal d'audit" "protection en ajout seul restaurée ($TRIG déclencheurs)" \
                  || ko "Journal d'audit" "déclencheurs de protection absents"

# ── 5. Rapport ───────────────────────────────────────────────────────────────
ecrire_rapport
if [ "$ECHECS" -ne 0 ]; then
  alerter "Vérification de restauration ÉCHOUÉE pour $NOM ($ECHECS contrôle(s)) — rapport : $RAPPORT"
  exit 1
fi
journaliser "✅ Sauvegarde $NOM restaurable et cohérente — rapport : $RAPPORT"
echo "$RAPPORT"
