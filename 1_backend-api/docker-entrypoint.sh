#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8000}"

# Configurar Apache para escuchar en el puerto dinámico asignado por Render
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Limpiar caches viejas y ejecutar migraciones de Laravel (ej. tabla configuraciones e índices)
php artisan config:clear || true
php artisan route:clear || true
php artisan migrate --force || true
php artisan config:cache || true
php artisan route:cache || true

exec apache2-foreground
