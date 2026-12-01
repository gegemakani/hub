#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Émission du certificat serveur signé par l'autorité interne
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage :
#   bash scripts/tls/emettre-certificat.sh <dossier_pki> <dossier_certs> <nom1> [nom2 …]
#
#   <nom> : adresses IP et/ou noms DNS du serveur, ex. 192.168.10.10 dgtt-hub.local
#   <dossier_certs> : dossier monté par la passerelle (docker/gateway/certs)
#
# Produit : fullchain.pem (serveur + autorité) et privkey.pem (droits 600).
# Clé ECDSA P-256, validité 397 jours (limite acceptée par les navigateurs).
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

PKI="${1:?Usage : $0 <pki> <certs> <nom1> [nom2…]}"
DEST="${2:?Usage : $0 <pki> <certs> <nom1> [nom2…]}"
shift 2
[ $# -ge 1 ] || { echo "❌  Indiquer au moins une adresse IP ou un nom DNS." >&2; exit 1; }

[ -f "$PKI/ca.key" ] && [ -f "$PKI/ca.crt" ] || { echo "❌  Autorité introuvable dans $PKI." >&2; exit 1; }

SAN=""
for nom in "$@"; do
  if [[ "$nom" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || [[ "$nom" == *:* ]]; then
    SAN="${SAN:+$SAN,}IP:$nom"
  else
    SAN="${SAN:+$SAN,}DNS:$nom"
  fi
done

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
umask 077

openssl ecparam -name prime256v1 -genkey -noout -out "$TMP/privkey.pem"
openssl req -new -key "$TMP/privkey.pem" -subj "/C=CG/O=DGTT/CN=$1" -out "$TMP/serveur.csr"

cat > "$TMP/ext.cnf" <<EOF
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature
extendedKeyUsage=serverAuth
subjectAltName=$SAN
authorityKeyIdentifier=keyid
subjectKeyIdentifier=hash
EOF

[ -f "$PKI/serial" ] || echo "0001" > "$PKI/serial"
openssl x509 -req -in "$TMP/serveur.csr" -CA "$PKI/ca.crt" -CAkey "$PKI/ca.key" \
  -CAserial "$PKI/serial" -days 397 -sha256 -extfile "$TMP/ext.cnf" \
  -out "$TMP/serveur.crt" 2>/dev/null

openssl verify -CAfile "$PKI/ca.crt" "$TMP/serveur.crt" > /dev/null

mkdir -p "$DEST"
cat "$TMP/serveur.crt" "$PKI/ca.crt" > "$DEST/fullchain.pem.nouveau"
cp "$TMP/privkey.pem" "$DEST/privkey.pem.nouveau"
chmod 644 "$DEST/fullchain.pem.nouveau"
chmod 600 "$DEST/privkey.pem.nouveau"
mv "$DEST/fullchain.pem.nouveau" "$DEST/fullchain.pem"
mv "$DEST/privkey.pem.nouveau" "$DEST/privkey.pem"

echo "✅  Certificat émis pour : $SAN"
openssl x509 -in "$DEST/fullchain.pem" -noout -subject -enddate
