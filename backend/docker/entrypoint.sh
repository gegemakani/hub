#!/bin/sh
set -e

echo "==> Découverte des packages Laravel…"
php artisan package:discover --ansi

echo "==> Génération du cache de configuration Laravel…"
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> Exécution des migrations…"
php artisan migrate --force

echo "==> Initialisation des données de base…"
php artisan db:seed --force

echo "==> Démarrage PHP-FPM…"
exec "$@"
