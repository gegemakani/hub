#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Sauvegarde chiffrée (base de données + pièces justificatives)
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage : bash scripts/sauvegarde/sauvegarder.sh [quotidienne|complete]
#
#   quotidienne : base PostgreSQL + stockage des fichiers (pièces justificatives)
#   complete    : idem + configuration du serveur (.env, certificats TLS),
#                 conservée plus longtemps
#
# Opérations en LECTURE SEULE sur la base (pg_dump). Rien n'est jamais supprimé
# de la base ni du stockage de l'application.
#
# Produits (dans DOSSIER_SAUVEGARDES) pour chaque sauvegarde <nom> :
#   <nom>.enc             archive chiffrée AES-256 (clé aléatoire unique)
#   <nom>.cle             clé aléatoire + empreinte de l'archive, chiffrées RSA-OAEP
#   <nom>.manifeste.json  inventaire en clair SANS donnée personnelle
#                         (volumes par table, nombre de fichiers, empreintes)
#   <nom>.sha256          empreintes SHA-256 des trois fichiers ci-dessus
# + historique.log et dernier-statut (supervision).
#
# Configuration : /etc/dgtt-hub/sauvegarde.conf (voir deploy/sauvegarde.conf.exemple)
# ou variables d'environnement. Principales :
#   DOSSIER_SAUVEGARDES   (défaut /var/backups/dgtt-hub)
#   CLE_PUBLIQUE          (défaut /etc/dgtt-hub/sauvegarde-publique.pem)
#   CONSERVATION_QUOTIDIENNE (14)   CONSERVATION_COMPLETE (8)
#   DESTINATION_DISTANTE  utilisateur@hote:/chemin  ou  /point/de/montage
#   ALERTE_CMD            commande appelée avec le message en cas d'échec
#   DB_CONTAINER          conteneur PostgreSQL (sinon : docker compose exec db)
#   STOCKAGE_DIR          dossier de stockage local (sinon : conteneur backend)
# ══════════════════════════════════════════════════════════════════════════════
set -Eeuo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=commun.sh
. "$ICI/commun.sh"
charger_configuration

TYPE="${1:-quotidienne}"
case "$TYPE" in quotidienne|complete) ;; *) echo "Usage : $0 [quotidienne|complete]" >&2; exit 2 ;; esac

PROJET_DIR="${PROJET_DIR:-$(cd "$ICI/../.." && pwd)}"
DOSSIER="${DOSSIER_SAUVEGARDES:-/var/backups/dgtt-hub}"
CLE_PUBLIQUE="${CLE_PUBLIQUE:-/etc/dgtt-hub/sauvegarde-publique.pem}"
CONSERVATION_QUOTIDIENNE="${CONSERVATION_QUOTIDIENNE:-14}"
CONSERVATION_COMPLETE="${CONSERVATION_COMPLETE:-8}"
DB_USER="$(lire_env_projet DB_USERNAME dgtt)"
DB_NAME="$(lire_env_projet DB_DATABASE dgtt_hub)"

ETAPE="préparation"
TRAVAIL=""
NOM=""

echec() {
  local code=$?
  trap - ERR
  alerter "ÉCHEC de la sauvegarde $TYPE (étape : $ETAPE, code $code)"
  if [ -d "$DOSSIER" ]; then
    echo "$(horodater)|$TYPE|${NOM:-?}|-|-|-|ECHEC:$ETAPE" >> "$DOSSIER/historique.log" || true
    echo "ECHEC $(horodater) $TYPE étape=$ETAPE" > "$DOSSIER/dernier-statut" || true
    # Aucune sauvegarde partielle n'est conservée
    [ -n "$NOM" ] && rm -f "$DOSSIER/$NOM".{enc,cle,manifeste.json,sha256} 2>/dev/null || true
  fi
  exit "$code"
}
nettoyer() { [ -n "$TRAVAIL" ] && rm -rf "$TRAVAIL"; }
trap echec ERR
trap nettoyer EXIT

# ── Contrôles préalables ─────────────────────────────────────────────────────
ETAPE="contrôles"
[ -f "$CLE_PUBLIQUE" ] || { journaliser "Clé publique introuvable : $CLE_PUBLIQUE"; false; }
openssl pkey -pubin -in "$CLE_PUBLIQUE" -noout 2>/dev/null || { journaliser "Clé publique invalide"; false; }
if grep -q "PRIVATE KEY" "$CLE_PUBLIQUE"; then
  journaliser "CLE_PUBLIQUE contient une clé PRIVÉE : refus (elle ne doit pas être sur le serveur)"; false
fi

umask 077
mkdir -p "$DOSSIER"
exec 9> "$DOSSIER/.verrou"
if command -v flock > /dev/null && ! flock -n 9; then
  journaliser "Une sauvegarde est déjà en cours"; false
fi
TRAVAIL="$(mktemp -d "$DOSSIER/.travail.XXXXXX")"

if [ -n "${DB_CONTAINER:-}" ]; then
  EXEC_DB=(docker exec -i "$DB_CONTAINER")
else
  EXEC_DB=(docker compose --project-directory "$PROJET_DIR" exec -T db)
fi
psql_q() { "${EXEC_DB[@]}" psql -U "$DB_USER" -d "$DB_NAME" -v ON_ERROR_STOP=1 -qtAX -c "$1"; }

REQ_COMPTAGES="SELECT table_name || '=' || (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM %I.%I', table_schema, table_name), false, true, '')))[1]::text FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY 1"

HORO="$(date +%Y%m%d_%H%M%S)"
NOM="dgtt-hub_${TYPE}_${HORO}"
journaliser "Sauvegarde $TYPE → $NOM"

# ── 1. Base de données ───────────────────────────────────────────────────────
ETAPE="comptage avant"
psql_q "$REQ_COMPTAGES" | tr -d '\r' > "$TRAVAIL/comptages.avant"

ETAPE="pg_dump"
"${EXEC_DB[@]}" pg_dump -U "$DB_USER" -d "$DB_NAME" -Fc --no-owner --no-privileges > "$TRAVAIL/base.dump"
[ "$(taille_fichier "$TRAVAIL/base.dump")" -ge 1024 ] || { journaliser "Archive de base anormalement petite"; false; }

ETAPE="contrôle pg_restore --list"
"${EXEC_DB[@]}" pg_restore --list < "$TRAVAIL/base.dump" > "$TRAVAIL/base.liste"

ETAPE="comptage après"
psql_q "$REQ_COMPTAGES" | tr -d '\r' > "$TRAVAIL/comptages.apres"
DERNIERE_MIGRATION="$(psql_q "SELECT migration FROM migrations ORDER BY id DESC LIMIT 1" | tr -d '\r')"

# ── 2. Stockage des fichiers (pièces justificatives) ─────────────────────────
ETAPE="archive du stockage"
if [ -n "${STOCKAGE_DIR:-}" ]; then
  tar -C "$STOCKAGE_DIR" -cf "$TRAVAIL/stockage.tar" .
else
  docker compose --project-directory "$PROJET_DIR" exec -T backend \
    tar -C /var/www/html/storage/app -cf - . > "$TRAVAIL/stockage.tar"
fi
NB_FICHIERS="$(tar -tf "$TRAVAIL/stockage.tar" | grep -cv '/$' || true)"
NB_PREUVES="$(tar -tf "$TRAVAIL/stockage.tar" | grep -cE '(^|/)preuves/[^/]+$' || true)"

# ── 3. Configuration (sauvegarde complète uniquement) ────────────────────────
ETAPE="configuration"
if [ "$TYPE" = "complete" ]; then
  mkdir -p "$TRAVAIL/configuration"
  [ -f "$PROJET_DIR/.env" ] && cp "$PROJET_DIR/.env" "$TRAVAIL/configuration/env"
  [ -d "$PROJET_DIR/docker/gateway/certs" ] && cp -r "$PROJET_DIR/docker/gateway/certs" "$TRAVAIL/configuration/certs"
  git -C "$PROJET_DIR" rev-parse HEAD > "$TRAVAIL/configuration/version-git" 2>/dev/null || true
fi

# ── 4. Manifeste (aucune donnée personnelle) ─────────────────────────────────
ETAPE="manifeste"
COMMIT="$(git -C "$PROJET_DIR" rev-parse --short HEAD 2>/dev/null || echo inconnu)"
{
  echo "{"
  echo "  \"format\": \"dgtt-hub-sauvegarde/1\","
  echo "  \"nom\": \"$NOM\","
  echo "  \"type\": \"$TYPE\","
  echo "  \"date\": \"$(horodater)\","
  echo "  \"serveur\": \"$(hostname)\","
  echo "  \"version_application\": \"$COMMIT\","
  echo "  \"base\": \"$DB_NAME\","
  echo "  \"derniere_migration\": \"$DERNIERE_MIGRATION\","
  echo "  \"base_dump_sha256\": \"$(sha256_fichier "$TRAVAIL/base.dump")\","
  echo "  \"stockage_tar_sha256\": \"$(sha256_fichier "$TRAVAIL/stockage.tar")\","
  echo "  \"stockage\": { \"fichiers\": $NB_FICHIERS, \"preuves\": $NB_PREUVES },"
  echo "  \"tables\": {"
  LC_ALL=C join -t= <(LC_ALL=C sort "$TRAVAIL/comptages.avant") <(LC_ALL=C sort "$TRAVAIL/comptages.apres") \
    | awk -F= '{ printf "%s    \"%s\": { \"avant\": %s, \"apres\": %s }", (NR>1?",\n":""), $1, $2, $3 } END { print "" }'
  echo "  }"
  echo "}"
} > "$TRAVAIL/manifeste.json"

# ── 5. Chiffrement ───────────────────────────────────────────────────────────
ETAPE="chiffrement"
ELEMENTS=(base.dump stockage.tar manifeste.json)
[ -d "$TRAVAIL/configuration" ] && ELEMENTS+=(configuration)
tar -C "$TRAVAIL" -cf "$TRAVAIL/contenu.tar" "${ELEMENTS[@]}"

# Clé aléatoire unique (jamais passée en ligne de commande, jamais écrite en clair hors du dossier de travail)
openssl rand -base64 48 | tr -d '\n' > "$TRAVAIL/secret"
openssl enc -aes-256-cbc -salt -pbkdf2 -iter 200000 -md sha256 \
  -pass stdin -in "$TRAVAIL/contenu.tar" -out "$TRAVAIL/$NOM.enc" < "$TRAVAIL/secret"
EMPREINTE_ENC="$(sha256_fichier "$TRAVAIL/$NOM.enc")"
# Enveloppe : clé + empreinte de l'archive chiffrée (lie la clé à CETTE archive)
{ cat "$TRAVAIL/secret"; echo; echo "$EMPREINTE_ENC"; } > "$TRAVAIL/enveloppe"
openssl pkeyutl -encrypt -pubin -inkey "$CLE_PUBLIQUE" \
  -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 \
  -in "$TRAVAIL/enveloppe" -out "$TRAVAIL/$NOM.cle"
rm -f "$TRAVAIL/secret" "$TRAVAIL/enveloppe" "$TRAVAIL/contenu.tar"

# ── 6. Publication atomique dans le dossier des sauvegardes ──────────────────
ETAPE="écriture"
cp "$TRAVAIL/manifeste.json" "$TRAVAIL/$NOM.manifeste.json"
for f in enc cle manifeste.json; do mv "$TRAVAIL/$NOM.$f" "$DOSSIER/$NOM.$f"; done
( cd "$DOSSIER" && for f in "$NOM.enc" "$NOM.cle" "$NOM.manifeste.json"; do
    echo "$(sha256_fichier "$f")  $f"; done ) > "$DOSSIER/$NOM.sha256"

ETAPE="contrôle d'intégrité"
[ "$(sha256_fichier "$DOSSIER/$NOM.enc")" = "$EMPREINTE_ENC" ] || { journaliser "Empreinte de l'archive incohérente"; false; }
TAILLE="$(taille_fichier "$DOSSIER/$NOM.enc")"

# ── 7. Copie hors du serveur ─────────────────────────────────────────────────
ETAPE="copie distante"
DISTANT="non configurée"
if [ -n "${DESTINATION_DISTANTE:-}" ]; then
  FICHIERS=("$DOSSIER/$NOM.enc" "$DOSSIER/$NOM.cle" "$DOSSIER/$NOM.manifeste.json" "$DOSSIER/$NOM.sha256")
  if [[ "$DESTINATION_DISTANTE" == *:* ]]; then
    HOTE="${DESTINATION_DISTANTE%%:*}"; CHEMIN="${DESTINATION_DISTANTE#*:}"
    # shellcheck disable=SC2086
    rsync -a --chmod=F600 -e "ssh ${SSH_OPTIONS:-}" "${FICHIERS[@]}" "$DESTINATION_DISTANTE/"
    # shellcheck disable=SC2086
    ssh ${SSH_OPTIONS:-} "$HOTE" "cd '$CHEMIN' && sha256sum -c --quiet '$NOM.sha256'"
  else
    mkdir -p "$DESTINATION_DISTANTE"
    cp "${FICHIERS[@]}" "$DESTINATION_DISTANTE/"
    ( cd "$DESTINATION_DISTANTE" && while read -r somme fichier; do
        [ "$(sha256_fichier "$fichier")" = "$somme" ] || { echo "Empreinte distante incorrecte : $fichier" >&2; exit 1; }
      done < "$NOM.sha256" )
  fi
  DISTANT="ok"
fi

# ── 8. Rotation (copie locale uniquement ; les copies distantes ne sont
#       jamais supprimées automatiquement) ─────────────────────────────────────
ETAPE="rotation"
GARDER=$([ "$TYPE" = "complete" ] && echo "$CONSERVATION_COMPLETE" || echo "$CONSERVATION_QUOTIDIENNE")
mapfile -t ANCIENNES < <(cd "$DOSSIER" && ls -1 "dgtt-hub_${TYPE}_"*.enc 2>/dev/null | sort -r | tail -n +"$((GARDER + 1))")
for ancienne in "${ANCIENNES[@]}"; do
  base="${ancienne%.enc}"
  rm -f "$DOSSIER/$base".{enc,cle,manifeste.json,sha256}
  journaliser "Rotation : $base supprimée (conservation $GARDER)"
done

# ── 9. Historique ────────────────────────────────────────────────────────────
ETAPE="historique"
echo "$(horodater)|$TYPE|$NOM|$TAILLE|$EMPREINTE_ENC|distant:$DISTANT|OK" >> "$DOSSIER/historique.log"
echo "OK $(horodater) $TYPE $NOM" > "$DOSSIER/dernier-statut"

journaliser "✅ Sauvegarde $TYPE réussie : $NOM ($TAILLE octets, $NB_FICHIERS fichiers dont $NB_PREUVES pièces, copie distante : $DISTANT)"
echo "$DOSSIER/$NOM.enc"
