#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Déchiffrement contrôlé d'une sauvegarde
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage : bash scripts/sauvegarde/dechiffrer.sh <sauvegarde.enc> <clé_privée.pem> <dossier_sortie>
#
# Contrôle les empreintes et le lien clé ↔ archive, puis extrait dans
# <dossier_sortie> (créé avec les droits 700) :
#   base.dump  stockage.tar  manifeste.json  [configuration/]
#
# ⚠ Le dossier de sortie contient des DONNÉES PERSONNELLES EN CLAIR :
#   le supprimer dès la restauration terminée (rm -rf).
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

ICI="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=commun.sh
. "$ICI/commun.sh"

ARCHIVE="${1:?Usage : $0 <sauvegarde.enc> <clé_privée.pem> <dossier_sortie>}"
CLE="${2:?clé privée requise}"
SORTIE="${3:?dossier de sortie requis}"
BASE="${ARCHIVE%.enc}"
DOSSIER_ARCHIVE="$(cd "$(dirname "$ARCHIVE")" && pwd)"

[ ! -e "$SORTIE" ] || [ -z "$(ls -A "$SORTIE" 2>/dev/null)" ] || { echo "❌  $SORTIE n'est pas vide." >&2; exit 1; }
umask 077
mkdir -p "$SORTIE"

for f in "$BASE".{enc,cle,manifeste.json,sha256}; do [ -f "$f" ] || { echo "❌  Fichier manquant : $f" >&2; exit 1; }; done
while read -r somme fichier; do
  [ "$(sha256_fichier "$DOSSIER_ARCHIVE/$fichier")" = "$somme" ] || { echo "❌  Empreinte incorrecte : $fichier" >&2; exit 1; }
done < "$BASE.sha256"

openssl pkeyutl -decrypt -inkey "$CLE" \
  -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 -pkeyopt rsa_mgf1_md:sha256 \
  -in "$BASE.cle" -out "$SORTIE/.enveloppe"
head -1 "$SORTIE/.enveloppe" | tr -d '\n' > "$SORTIE/.secret"
if [ "$(sha256_fichier "$ARCHIVE")" != "$(sed -n 2p "$SORTIE/.enveloppe" | tr -d '\r\n')" ]; then
  rm -f "$SORTIE/.enveloppe" "$SORTIE/.secret"
  echo "❌  La clé ne correspond pas à cette archive." >&2; exit 1
fi
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -pass stdin \
  -in "$ARCHIVE" -out "$SORTIE/.contenu.tar" < "$SORTIE/.secret"
rm -f "$SORTIE/.enveloppe" "$SORTIE/.secret"
tar -C "$SORTIE" -xf "$SORTIE/.contenu.tar"
rm -f "$SORTIE/.contenu.tar"

grep -q "\"base_dump_sha256\": \"$(sha256_fichier "$SORTIE/base.dump")\"" "$SORTIE/manifeste.json" \
  || { echo "❌  base.dump ne correspond pas au manifeste." >&2; exit 1; }
grep -q "\"stockage_tar_sha256\": \"$(sha256_fichier "$SORTIE/stockage.tar")\"" "$SORTIE/manifeste.json" \
  || { echo "❌  stockage.tar ne correspond pas au manifeste." >&2; exit 1; }

echo "✅  Sauvegarde déchiffrée et contrôlée dans $SORTIE"
echo "    ⚠ Données personnelles en clair : supprimer ce dossier après usage."
