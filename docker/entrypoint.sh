#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: Falta definir la variable de entorno APP_KEY en Render." >&2
    exit 1
fi

# Configurar Apache para escuchar en el puerto dinámico asignado por Render
printf "Listen %s\n" "${PORT}" > /etc/apache2/ports.conf
sed "s/__PORT__/${PORT}/g" /etc/apache2/sites-available/000-default.conf.template > /etc/apache2/sites-available/000-default.conf

# Asegurar directorios escribibles antes de ejecutar comandos artisan
mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Reconstruir caché con las variables de entorno actuales (no usar route:cache por rutas closure en web.php)
php artisan config:clear
php artisan view:clear

if [ "${RUN_MIGRATIONS:-true}" = "true" ] && [ -n "${DB_HOST:-}${DB_URL:-}" ]; then
    php artisan migrate --force
    php artisan db:seed --class=RoleAndUserSeeder --force
fi

php artisan config:cache
php artisan view:cache

# Reaplicar permisos tras comandos artisan ejecutados como root
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

exec apache2-foreground
