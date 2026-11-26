#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Certificat public Let's Encrypt (uniquement avec un nom de domaine
# public pointant vers le serveur et le port 80 joignable depuis Internet)
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage :
#   bash scripts/tls/letsencrypt.sh obtenir  dgtt-hub.gouv.cg admin@dgtt.gov
#   bash scripts/tls/letsencrypt.sh renouveler
#
# Défi HTTP-01 via le dossier /.well-known/acme-challenge servi par la passerelle.
# Les certificats sont copiés dans docker/gateway/certs (fullchain.pem, privkey.pem).
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

PROJET_DIR="${PROJET_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
cd "$PROJET_DIR"
VOLUME_WEBROOT="$(docker compose config --volumes | grep -x acme_webroot >/dev/null && echo "$(basename "$PROJET_DIR")_acme_webroot")"
LE_DIR="${LE_DIR:-/etc/dgtt-hub/letsencrypt}"
mkdir -p "$LE_DIR"

certbot() {
  docker run --rm -v "$LE_DIR:/etc/letsencrypt" -v "${VOLUME_WEBROOT:-acme_webroot}:/var/www/acme" \
    certbot/certbot "$@"
}

copier() {
  local domaine
  domaine="$(ls "$LE_DIR/live" | grep -v README | head -1)"
  install -m 644 "$LE_DIR/live/$domaine/fullchain.pem" docker/gateway/certs/fullchain.pem
  install -m 600 "$LE_DIR/live/$domaine/privkey.pem"   docker/gateway/certs/privkey.pem
}

case "${1:-}" in
  obtenir)
    DOMAINE="${2:?Domaine requis}"; EMAIL="${3:?E-mail requis}"
    certbot certonly --webroot -w /var/www/acme -d "$DOMAINE" --email "$EMAIL" --agree-tos --no-eff-email --non-interactive
    copier
    ;;
  renouveler)
    certbot renew --webroot -w /var/www/acme --quiet
    copier
    ;;
  *)
    echo "Usage : $0 obtenir <domaine> <email> | renouveler" >&2; exit 1 ;;
esac
echo "✅  Certificat Let's Encrypt en place : docker/gateway/certs/"
