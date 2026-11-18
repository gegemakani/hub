#!/bin/bash
# Script de déploiement — DGTT Hub
#
# V1.1 : déploiement CONTRÔLÉ de la base de production
#   1. Sauvegarde complète de la base (si une installation existe déjà)
#   2. Vérification que la sauvegarde est restaurable (base temporaire isolée)
#   3. Aperçu des migrations en attente (--pretend, aucune écriture)
#   4. Construction et démarrage (le backend n'exécute que `migrate`, jamais
#      migrate:fresh / db:wipe — ces commandes sont interdites en production)
#
# Toute erreur aux étapes 1 à 3 ARRÊTE le déploiement : la version en place
# continue de fonctionner.
set -e

# ── Vérifications préalables ──────────────────────────────────────────────────
if [ ! -f .env ]; then
  echo "❌  Fichier .env manquant."
  echo "    Créez-le : cp .env.docker .env  puis remplissez-le."
  exit 1
fi

if grep -q "CHANGEME\|ChangezCe\|ChangezCette" .env; then
  echo "❌  Le fichier .env contient encore des valeurs par défaut."
  echo "    Mettez à jour APP_KEY, DB_PASSWORD, ADMIN_PASSWORD,"
  echo "    REVERB_APP_KEY, REVERB_APP_SECRET et SERVER_HOST."
  exit 1
fi

# ── Protection de la base existante ───────────────────────────────────────────
if docker compose ps --status running --services 2>/dev/null | grep -qx db; then
  echo "==> Base existante détectée : sauvegarde avant mise à jour…"
  DUMP=$(bash scripts/db/backup.sh)

  echo ""
  echo "==> Vérification de la restaurabilité de la sauvegarde…"
  bash scripts/db/verify-restore.sh "$DUMP"

  if docker compose ps --status running --services 2>/dev/null | grep -qx backend; then
    echo ""
    echo "==> Migrations en attente (aperçu, aucune exécution) :"
    docker compose exec -T backend php artisan migrate:status --pending --no-ansi || true
  fi
  echo ""
  echo "✅  Sauvegarde vérifiée : $DUMP"
  echo "    (restauration d'urgence : voir docs/V1.1_COMPTE_RENDU.md § Retour arrière)"
else
  echo "==> Aucune base en cours d'exécution : première installation (pas de sauvegarde)."
fi

# ── Déploiement ───────────────────────────────────────────────────────────────
echo ""
echo "==> Construction et démarrage des conteneurs…"
docker compose pull db nginx 2>/dev/null || true
docker compose up --build -d

echo ""
echo "==> En attente du démarrage de la base de données…"
docker compose wait db 2>/dev/null || sleep 15

echo ""
echo "✅  Déploiement terminé !"
echo ""

# Lire SERVER_HOST depuis .env
SERVER_HOST=$(grep '^SERVER_HOST=' .env | cut -d= -f2)
echo "   Frontend  : http://${SERVER_HOST}:3097"
echo "   API       : http://${SERVER_HOST}:8000"
echo "   WebSocket : ws://${SERVER_HOST}:8080"
echo ""
echo "   Logs : docker compose logs -f backend   (vérifier « Exécution des migrations »)"
