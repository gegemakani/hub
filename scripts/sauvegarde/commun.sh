#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Fonctions communes aux scripts de sauvegarde (sourcé)
# ══════════════════════════════════════════════════════════════════════════════

# Fichier de configuration (facultatif) : /etc/dgtt-hub/sauvegarde.conf
# ou chemin donné par DGTT_SAUVEGARDE_CONF. Les variables d'environnement
# déjà définies sont prioritaires.
charger_configuration() {
  local conf="${DGTT_SAUVEGARDE_CONF:-/etc/dgtt-hub/sauvegarde.conf}"
  if [ -f "$conf" ]; then
    local ligne cle valeur
    while IFS= read -r ligne || [ -n "$ligne" ]; do
      ligne="${ligne%$'\r'}"
      case "$ligne" in ''|'#'*) continue ;; esac
      cle="${ligne%%=*}"; valeur="${ligne#*=}"
      valeur="${valeur%\"}"; valeur="${valeur#\"}"
      [[ "$cle" =~ ^[A-Z_][A-Z0-9_]*$ ]] || continue
      [ -z "${!cle:-}" ] && export "$cle=$valeur"
    done < "$conf"
  fi
}

# Lecture d'une valeur du .env du projet (sans jamais l'afficher)
lire_env_projet() {
  local cle="$1" defaut="$2" fichier="${PROJET_DIR:-.}/.env"
  if [ -n "${!cle:-}" ]; then echo "${!cle}"; return; fi
  if [ -f "$fichier" ] && grep -q "^${cle}=" "$fichier"; then
    grep "^${cle}=" "$fichier" | tail -1 | cut -d= -f2- | tr -d '"' | tr -d "'" | tr -d '\r'
    return
  fi
  echo "$defaut"
}

horodater() { date '+%Y-%m-%dT%H:%M:%S%z'; }

journaliser() { echo "[$(horodater)] $*" >&2; }

# Alerte : commande définie par l'exploitant (courriel, SMS, supervision…),
# qui reçoit le message sur son entrée standard, par exemple :
#   ALERTE_CMD='mail -s "DGTT Hub : alerte sauvegarde" exploitation@exemple'
# Le message ne contient jamais de secret.
alerter() {
  local message="$1"
  journaliser "ALERTE : $message"
  if [ -n "${ALERTE_CMD:-}" ]; then
    echo "DGTT Hub — $message" | sh -c "$ALERTE_CMD" || journaliser "La commande d'alerte a échoué"
  fi
}

sha256_fichier() {
  if command -v sha256sum > /dev/null; then sha256sum "$1" | cut -d' ' -f1
  else openssl dgst -sha256 "$1" | sed 's/^.*= //'; fi
}

taille_fichier() { wc -c < "$1" | tr -d ' '; }
