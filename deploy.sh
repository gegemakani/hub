#!/bin/bash
# Script de déploiement — DGTT Hub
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

# ── Déploiement ───────────────────────────────────────────────────────────────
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
echo "   Logs : docker compose logs -f"
