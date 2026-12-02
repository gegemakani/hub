#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Installation de l'autorité de certification interne sur Ubuntu
# (postes d'agents, borne d'accueil)
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage (sur le poste Ubuntu, avec le fichier PUBLIC ca.crt) :
#   sudo bash installer-autorite-ubuntu.sh ca.crt
#
# Effet :
#   1. magasin du système (/usr/local/share/ca-certificates) → curl, wget, etc. ;
#   2. Chrome / Chromium / Edge : base NSS de chaque utilisateur du poste
#      (~/.pki/nssdb, et celle de Chromium installé en snap) ;
#   3. Firefox (deb ou snap) : stratégie d'entreprise /etc/firefox/policies.
#
# Ne JAMAIS utiliser ce script avec ca.key (clé privée) : il le refuse.
# Désinstallation : sudo bash installer-autorite-ubuntu.sh --retirer
# ══════════════════════════════════════════════════════════════════════════════
set -euo pipefail

NOM="dgtt-hub-ca"
LIBELLE="DGTT Hub - Autorite interne"
SYSTEME="/usr/local/share/ca-certificates/${NOM}.crt"
POLITIQUE="/etc/firefox/policies/policies.json"

arreter() { echo "❌  $*" >&2; exit 1; }
[ "$(id -u)" -eq 0 ] || arreter "À lancer avec sudo : sudo bash $0 ca.crt"

bases_nss() {
  # Bases NSS de chaque utilisateur ayant un dossier personnel
  for home in /home/*; do
    [ -d "$home" ] || continue
    echo "$home|$home/.pki/nssdb"
    [ -d "$home/snap/chromium" ] && echo "$home|$home/snap/chromium/current/.pki/nssdb"
  done
  return 0
}

if [ "${1:-}" = "--retirer" ]; then
  rm -f "$SYSTEME" && update-ca-certificates --fresh > /dev/null
  if command -v certutil > /dev/null; then
    bases_nss | while IFS='|' read -r home base; do
      [ -d "$base" ] && certutil -d "sql:$base" -D -n "$LIBELLE" 2> /dev/null || true
    done
  fi
  echo "✅  Autorité DGTT Hub retirée (supprimez à la main la ligne correspondante dans $POLITIQUE si besoin)."
  exit 0
fi

CA="${1:-}"
[ -n "$CA" ] && [ -f "$CA" ] || arreter "Fichier introuvable. Usage : sudo bash $0 ca.crt"
grep -q "PRIVATE KEY" "$CA" && arreter "Ce fichier contient une CLÉ PRIVÉE. N'installez que ca.crt (certificat public)."
openssl x509 -in "$CA" -noout 2> /dev/null || arreter "$CA n'est pas un certificat PEM valide."
openssl x509 -in "$CA" -noout -text | grep -q "CA:TRUE" || arreter "$CA n'est pas un certificat d'autorité (CA:TRUE absent)."

echo "==> Autorité : $(openssl x509 -in "$CA" -noout -subject | sed 's/^subject=//')"
echo "    Empreinte SHA-256 : $(openssl x509 -in "$CA" -noout -fingerprint -sha256 | cut -d= -f2)"
echo "    (comparez-la à celle communiquée par l'administrateur avant de continuer)"

# 1. Magasin du système
install -m 644 "$CA" "$SYSTEME"
update-ca-certificates > /dev/null
echo "✅  Magasin du système mis à jour"

# 2. Navigateurs Chromium (NSS)
if ! command -v certutil > /dev/null; then
  echo "==> Installation de libnss3-tools (certutil)…"
  apt-get install -y -qq libnss3-tools > /dev/null
fi
bases_nss | while IFS='|' read -r home base; do
  proprietaire="$(stat -c '%U' "$home")"
  if [ ! -d "$base" ]; then
    sudo -u "$proprietaire" mkdir -p "$base"
    sudo -u "$proprietaire" certutil -d "sql:$base" -N --empty-password
  fi
  sudo -u "$proprietaire" certutil -d "sql:$base" -D -n "$LIBELLE" 2> /dev/null || true
  sudo -u "$proprietaire" certutil -d "sql:$base" -A -t "C,," -n "$LIBELLE" -i "$CA"
  echo "✅  Chrome/Chromium : $base"
done

# 3. Firefox (stratégie d'entreprise, valable pour la version deb et snap)
mkdir -p "$(dirname "$POLITIQUE")"
if [ -f "$POLITIQUE" ] && ! grep -q "$NOM" "$POLITIQUE"; then
  echo "⚠  $POLITIQUE existe déjà : ajoutez-y à la main, dans \"policies\" :"
  echo "     \"Certificates\": { \"ImportEnterpriseRoots\": true, \"Install\": [\"$SYSTEME\"] }"
else
  cat > "$POLITIQUE" <<EOF
{
  "policies": {
    "Certificates": {
      "ImportEnterpriseRoots": true,
      "Install": ["$SYSTEME"]
    }
  }
}
EOF
  echo "✅  Firefox : $POLITIQUE"
fi

echo ""
echo "Terminé. Fermez puis rouvrez complètement le navigateur, puis ouvrez https://<serveur>/ :"
echo "aucune alerte de sécurité ne doit apparaître."
