#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Création de l'autorité de certification interne (réseau local)
# ══════════════════════════════════════════════════════════════════════════════
#
# À utiliser lorsque le serveur n'a PAS de nom de domaine public (adresse IP du
# réseau local, ex. 192.168.10.10). Let's Encrypt est alors impossible.
#
# Produit, dans le dossier indiqué (HORS du dépôt Git) :
#   ca.key  clé privée de l'autorité — À CONSERVER HORS LIGNE (coffre, clé USB chiffrée)
#   ca.crt  certificat PUBLIC de l'autorité — à installer sur les postes et à
#           intégrer à l'application TV (android/certs/dgtt-ca.pem)
#
# Usage : bash scripts/tls/creer-autorite-interne.sh /chemin/securise/pki
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

PKI="${1:?Usage : $0 <dossier_pki_hors_depot>}"

case "$(cd "$(dirname "$PKI")" 2>/dev/null && pwd)/" in
  "$(cd "$(dirname "$0")/../.." && pwd)/"*)
    echo "❌  Le dossier PKI ne doit pas se trouver dans le dépôt Git." >&2; exit 1 ;;
esac

mkdir -p "$PKI"
chmod 700 "$PKI"

if [ -f "$PKI/ca.key" ]; then
  echo "❌  $PKI/ca.key existe déjà : refus d'écraser l'autorité existante." >&2
  exit 1
fi

umask 077
openssl genrsa -out "$PKI/ca.key" 4096 2>/dev/null
openssl req -x509 -new -key "$PKI/ca.key" -sha256 -days 3650 \
  -subj "/C=CG/O=Direction Generale des Transports Terrestres/OU=DGTT Hub/CN=DGTT Hub - Autorite de certification interne" \
  -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
  -addext "keyUsage=critical,keyCertSign,cRLSign" \
  -addext "subjectKeyIdentifier=hash" \
  -out "$PKI/ca.crt"
chmod 600 "$PKI/ca.key"
chmod 644 "$PKI/ca.crt"
echo "0001" > "$PKI/serial"

echo "✅  Autorité créée (validité 10 ans)"
echo "    Clé privée  : $PKI/ca.key   ← à sauvegarder HORS LIGNE"
echo "    Certificat  : $PKI/ca.crt   ← public : postes, navigateurs, application TV"
openssl x509 -in "$PKI/ca.crt" -noout -subject -enddate -fingerprint -sha256
