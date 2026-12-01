#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Génération de la paire de clés de chiffrement des sauvegardes
# ══════════════════════════════════════════════════════════════════════════════
#
# Chiffrement hybride :
#   - chaque sauvegarde est chiffrée (AES-256) avec une clé ALÉATOIRE unique ;
#   - cette clé est elle-même chiffrée avec la clé PUBLIQUE RSA-4096 (OAEP/SHA-256).
#
# Le serveur de production ne détient QUE la clé publique : il peut créer des
# sauvegardes mais ne peut pas les relire. La clé PRIVÉE est conservée hors du
# serveur (coffre, support chiffré hors ligne, serveur de secours) et n'est
# nécessaire que pour restaurer ou vérifier une sauvegarde.
#
# ⚠ Perdre la clé privée = perdre TOUTES les sauvegardes. En conserver au moins
#   deux copies, en deux lieux distincts, sous la responsabilité de deux personnes.
#
# Usage : bash scripts/sauvegarde/generer-cles.sh <dossier_hors_depot>
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

DOSSIER="${1:?Usage : $0 <dossier_hors_depot>}"
RACINE_DEPOT="$(cd "$(dirname "$0")/../.." && pwd)"

# Contrôle AVANT toute création : jamais de clé dans le dépôt
PARENT="$(cd "$(dirname "$DOSSIER")" 2>/dev/null && pwd)" || { echo "❌  Dossier parent introuvable." >&2; exit 1; }
case "$PARENT/$(basename "$DOSSIER")/" in
  "$RACINE_DEPOT"/*)
    echo "❌  Les clés ne doivent pas se trouver dans le dépôt Git." >&2
    exit 1 ;;
esac
mkdir -p "$DOSSIER"
DOSSIER="$(cd "$DOSSIER" && pwd)"

PRIVEE="$DOSSIER/sauvegarde-privee.pem"
PUBLIQUE="$DOSSIER/sauvegarde-publique.pem"

if [ -e "$PRIVEE" ] || [ -e "$PUBLIQUE" ]; then
  echo "❌  Des clés existent déjà dans $DOSSIER : aucune n'est écrasée." >&2
  exit 1
fi

umask 077
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -out "$PRIVEE" 2>/dev/null
openssl pkey -in "$PRIVEE" -pubout -out "$PUBLIQUE"
chmod 600 "$PRIVEE"
chmod 644 "$PUBLIQUE"

echo "✅  Clés générées :"
echo "    Publique (à installer sur le serveur)  : $PUBLIQUE"
echo "    PRIVÉE   (à retirer du serveur, 2 copies hors ligne) : $PRIVEE"
echo "    Empreinte de la clé publique :"
openssl pkey -pubin -in "$PUBLIQUE" -outform DER | openssl dgst -sha256 | sed 's/^.*= /      /'
