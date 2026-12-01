#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub V1.2 — Tests automatisés de la chaîne sauvegarde / restauration
# ══════════════════════════════════════════════════════════════════════════════
#
# À exécuter sur une base de TEST uniquement (copie), jamais sur la production :
#   DB_CONTAINER=<conteneur postgres> DB_DATABASE=<base>_test DB_USERNAME=dgtt \
#   STOCKAGE_DIR=<copie du stockage> bash scripts/sauvegarde/tester.sh <dossier_temporaire>
#
# Scénarios :
#   1. sauvegarde quotidienne chiffrée + copie distante vérifiée
#   2. vérification de restauration complète → succès
#   3. archive altérée → refus (empreinte)
#   4. archive remplacée avec empreintes recalculées → refus (lien clé ↔ archive)
#   5. mauvaise clé privée → refus
#   6. pièce justificative manquante → détectée
#   7. sauvegarde complète (configuration incluse)
#   8. rotation locale ; copies distantes conservées
#   9. échec de sauvegarde → alerte + historique, aucun fichier partiel
# ══════════════════════════════════════════════════════════════════════════════
set -uo pipefail

T="${1:?Usage : $0 <dossier_temporaire_vide>}"
ICI="$(cd "$(dirname "$0")" && pwd)"
case "${DB_DATABASE:-}" in
  *_test|*_testing|*_sauv_test) ;;
  *) echo "❌  DB_DATABASE doit désigner une base de TEST (suffixe _test / _testing)." >&2; exit 2 ;;
esac
[ -n "${DB_CONTAINER:-}" ] && [ -n "${STOCKAGE_DIR:-}" ] || { echo "DB_CONTAINER et STOCKAGE_DIR requis" >&2; exit 2; }

mkdir -p "$T"
export DGTT_SAUVEGARDE_CONF=/dev/null DOSSIER_SAUVEGARDES="$T/sauvegardes" DESTINATION_DISTANTE="$T/distant"
export CLE_PUBLIQUE="$T/cles/sauvegarde-publique.pem" ALERTE_CMD='sed "s/^/ALERTE: /"'
REUSSIS=0; ECHOUES=0
verifier() { if [ "$2" = "$3" ]; then echo "  ✅ $1"; REUSSIS=$((REUSSIS+1)); else echo "  ❌ $1 (attendu $3, obtenu $2)"; ECHOUES=$((ECHOUES+1)); fi; }

[ -f "$CLE_PUBLIQUE" ] || bash "$ICI/generer-cles.sh" "$T/cles" > /dev/null
bash "$ICI/generer-cles.sh" "$T/autres-cles" > /dev/null 2>&1 || true
PRIVEE="$T/cles/sauvegarde-privee.pem"

echo "1. Sauvegarde quotidienne"
A=$(bash "$ICI/sauvegarder.sh" quotidienne 2>/dev/null); verifier "sauvegarde créée" "$?" 0
verifier "copie distante présente" "$(ls "$T/distant"/*.enc 2>/dev/null | wc -l | tr -d ' ')" 1
verifier "aucune donnée lisible dans l'archive" "$(grep -ac PGDMP "$A")" 0

echo "2. Vérification de restauration"
bash "$ICI/restaurer-verifier.sh" "$A" --cle-privee "$PRIVEE" > /dev/null 2>&1; verifier "restaurable et cohérente" "$?" 0

echo "3. Archive altérée"
cp "$A" "$T/sauvegarde.bak"
printf 'X' | dd of="$A" bs=1 seek=5000 conv=notrunc 2>/dev/null
bash "$ICI/restaurer-verifier.sh" "$A" --cle-privee "$PRIVEE" > /dev/null 2>&1; verifier "refusée" "$?" 1

echo "4. Archive substituée avec empreintes recalculées"
NOMA="$(basename "${A%.enc}")"
( cd "$(dirname "$A")" && for f in "$NOMA.enc" "$NOMA.cle" "$NOMA.manifeste.json"; do
    echo "$(sha256sum "$f" | cut -d' ' -f1)  $f"; done > "$NOMA.sha256" )
bash "$ICI/restaurer-verifier.sh" "$A" --cle-privee "$PRIVEE" > /dev/null 2>&1; verifier "refusée" "$?" 1
cp "$T/sauvegarde.bak" "$A"
( cd "$(dirname "$A")" && for f in "$NOMA.enc" "$NOMA.cle" "$NOMA.manifeste.json"; do
    echo "$(sha256sum "$f" | cut -d' ' -f1)  $f"; done > "$NOMA.sha256" )

echo "5. Mauvaise clé privée"
bash "$ICI/restaurer-verifier.sh" "$A" --cle-privee "$T/autres-cles/sauvegarde-privee.pem" > /dev/null 2>&1; verifier "refusée" "$?" 1

echo "6. Pièce justificative manquante"
PIECE="$(find "$STOCKAGE_DIR" -path '*preuves*' -type f | head -1)"
if [ -n "$PIECE" ]; then
  mv "$PIECE" "$T/piece.mise-de-cote"
  B=$(bash "$ICI/sauvegarder.sh" quotidienne 2>/dev/null)
  mv "$T/piece.mise-de-cote" "$PIECE"
  bash "$ICI/restaurer-verifier.sh" "$B" --cle-privee "$PRIVEE" > /dev/null 2>&1; verifier "détectée (échec)" "$?" 1
  verifier "signalée dans le rapport" "$(grep -l 'absente(s) du stockage' "$T/sauvegardes/rapports/"*"$(basename "${B%.enc}")"* | wc -l | tr -d ' ')" 1
else
  echo "  (aucune pièce dans le stockage de test : scénario ignoré)"
fi

echo "7. Sauvegarde complète"
C=$(bash "$ICI/sauvegarder.sh" complete 2>/dev/null); verifier "créée" "$?" 0
bash "$ICI/restaurer-verifier.sh" "$C" --cle-privee "$PRIVEE" > /dev/null 2>&1; verifier "restaurable" "$?" 0

echo "8. Rotation"
CONSERVATION_QUOTIDIENNE=1 bash "$ICI/sauvegarder.sh" quotidienne > /dev/null 2>&1
verifier "une seule quotidienne conservée localement" "$(ls "$T/sauvegardes"/dgtt-hub_quotidienne_*.enc | wc -l | tr -d ' ')" 1
verifier "copies distantes conservées" "$( [ "$(ls "$T/distant"/dgtt-hub_quotidienne_*.enc | wc -l)" -ge 2 ] && echo oui)" oui

echo "9. Échec de sauvegarde"
AVANT=$(ls "$T/sauvegardes"/*.enc | wc -l)
SORTIE=$(DB_DATABASE=base_inexistante_test bash "$ICI/sauvegarder.sh" quotidienne 2>&1); CODE=$?
verifier "code d'échec non nul" "$([ "$CODE" -ne 0 ] && echo oui)" oui
verifier "alerte émise" "$(echo "$SORTIE" | grep -c '^ALERTE:')" 1
verifier "historique ECHEC" "$(tail -1 "$T/sauvegardes/historique.log" | grep -c ECHEC)" 1
verifier "aucun fichier partiel" "$(ls "$T/sauvegardes"/*.enc | wc -l)" "$AVANT"

echo
echo "Résultat : $REUSSIS réussi(s), $ECHOUES échoué(s)"
[ "$ECHOUES" -eq 0 ]
