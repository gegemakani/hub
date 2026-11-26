#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Renouvellement automatique du certificat de la passerelle
# ══════════════════════════════════════════════════════════════════════════════
#
# Lancé chaque jour (deploy/systemd/dgtt-certificat.timer ou cron).
#  - Certificat valide plus de RENOUVELER_AVANT_JOURS (30) : rien à faire.
#  - Sinon :
#      MODE=interne      → réémission avec l'autorité interne (PKI_DIR doit contenir ca.key)
#      MODE=letsencrypt  → certbot renew (voir letsencrypt.sh)
#    puis rechargement de la passerelle sans coupure (nginx -s reload).
#  - Échec ou autorité absente : alerte (ALERTE_CMD) et code retour 1.
#
# Configuration : /etc/dgtt-hub/tls.conf (ou variables d'environnement)
#   MODE=interne | letsencrypt
#   PKI_DIR=/etc/dgtt-hub/pki          (mode interne)
#   NOMS="192.168.10.10 dgtt-hub.local" (mode interne)
#   PROJET_DIR=/opt/dgtt-hub
#   ALERTE_CMD='mail -s "DGTT Hub : certificat" admin@dgtt.gov'
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

CONF_TLS="${DGTT_TLS_CONF:-/etc/dgtt-hub/tls.conf}"
[ -f "$CONF_TLS" ] && . "$CONF_TLS"

MODE="${MODE:-interne}"
PROJET_DIR="${PROJET_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}"
CERTS="$PROJET_DIR/docker/gateway/certs"
JOURS="${RENOUVELER_AVANT_JOURS:-30}"

alerter() {
  echo "⚠  $1" >&2
  if [ -n "${ALERTE_CMD:-}" ]; then echo "$1" | sh -c "$ALERTE_CMD" || true; fi
}

if [ -f "$CERTS/fullchain.pem" ] && openssl x509 -in "$CERTS/fullchain.pem" -noout -checkend $((JOURS * 86400)) > /dev/null; then
  echo "Certificat valide jusqu'au $(openssl x509 -in "$CERTS/fullchain.pem" -noout -enddate | cut -d= -f2) : aucun renouvellement."
  exit 0
fi

echo "==> Renouvellement nécessaire (expiration dans moins de $JOURS jours)."

case "$MODE" in
  interne)
    if [ ! -f "${PKI_DIR:-/nonexistent}/ca.key" ]; then
      alerter "Certificat DGTT Hub à renouveler mais clé de l'autorité absente ($PKI_DIR). Renouvellement manuel requis : scripts/tls/emettre-certificat.sh"
      exit 1
    fi
    # shellcheck disable=SC2086
    bash "$PROJET_DIR/scripts/tls/emettre-certificat.sh" "$PKI_DIR" "$CERTS" ${NOMS:?NOMS non défini}
    ;;
  letsencrypt)
    bash "$PROJET_DIR/scripts/tls/letsencrypt.sh" renouveler
    ;;
  *)
    alerter "MODE de certificat inconnu : $MODE"; exit 1 ;;
esac

if (cd "$PROJET_DIR" && docker compose exec -T gateway nginx -t && docker compose exec -T gateway nginx -s reload); then
  echo "✅  Certificat renouvelé et passerelle rechargée."
else
  alerter "Certificat DGTT Hub renouvelé mais rechargement de la passerelle en échec."
  exit 1
fi
