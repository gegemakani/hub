#!/bin/sh
set -e

echo "==> Découverte des packages Laravel…"
php artisan package:discover --ansi

echo "==> Génération du cache de configuration Laravel…"
php artisan config:cache
php artisan route:cache
php artisan view:cache

# V1.1 : migrations ADDITIVES uniquement. migrate:fresh, migrate:refresh,
# migrate:reset, migrate:rollback et db:wipe sont interdits en production
# (AppServiceProvider). AUTO_MIGRATE=false permet de lancer les migrations
# manuellement après sauvegarde (php artisan migrate --force).
# V1.2 : désactivé par défaut (deploy.sh migre APRÈS sauvegarde vérifiée).
if [ "${AUTO_MIGRATE:-false}" = "true" ]; then
  echo "==> Migrations en attente :"
  php artisan migrate:status --pending --no-ansi || true
  echo "==> Exécution des migrations (additives)…"
  php artisan migrate --force
else
  echo "==> AUTO_MIGRATE=false : migrations NON exécutées automatiquement."
fi

echo "==> Initialisation des données de base (idempotente)…"
php artisan db:seed --force

echo "==> Démarrage PHP-FPM…"
exec "$@"
