#!/usr/bin/env bash
set -euo pipefail

echo "=== Despliegue B40 en Hostinger ==="
if [ ! -f ".env" ]; then
  echo "ERROR: Falta el archivo .env en la raíz privada de la aplicación."
  exit 1
fi

composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
php artisan package:discover --ansi
php artisan migrate --force
php artisan db:seed --class=AppSettingsSeeder --force
ln -sfn "$(pwd)/storage/app/public" "$(pwd)/public/storage"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
chmod -R 775 storage bootstrap/cache

echo "Despliegue completado. Verifica https://TU-DOMINIO/up"
