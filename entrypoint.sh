#!/bin/bash
set -e
cd /var/www/html

# Install Laravel itself if src/ is still empty
if [ ! -f "composer.json" ]; then
    echo "==> Installing Laravel..."
    composer create-project laravel/laravel /tmp/laravel_new --no-interaction
    cp -a /tmp/laravel_new/. /var/www/html/
    rm -rf /tmp/laravel_new
fi

# Install dependencies if vendor/ is missing (e.g. after a fresh clone)
if [ ! -d "vendor" ]; then
    echo "==> Installing Composer dependencies..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

# Las credenciales llegan como variables de entorno desde docker-compose.yml,
# que a su vez las lee del .env de la raíz del repo (ver .env.example). Acá no
# hay valores hardcodeados: este archivo se commitea, ese .env no.
#
# Llegan como MYSQL_* y recién acá se convierten en DB_* dentro del .env de
# Laravel. Si se exportaran como DB_* al contenedor, Laravel las leería del
# entorno y le ganarían al phpunit.xml, que fija DB_DATABASE=:memory: sin
# force="true" — los tests dejarían de correr en memoria.
: "${MYSQL_DATABASE:?falta MYSQL_DATABASE (revisar el .env de la raíz)}"
: "${MYSQL_USER:?falta MYSQL_USER (revisar el .env de la raíz)}"
: "${MYSQL_PASSWORD:?falta MYSQL_PASSWORD (revisar el .env de la raíz)}"

# Create and configure .env
if [ ! -f ".env" ]; then
    echo "==> Creating .env"
    cp .env.example .env
    # Delimitador | en todas: una password puede traer / y romper el s///.
    sed -i \
        -e "s|^APP_URL=.*|APP_URL=http://localhost:5555|" \
        -e "s|^DB_CONNECTION=.*|DB_CONNECTION=mysql|" \
        -e "s|^# *DB_HOST=.*|DB_HOST=db|" \
        -e "s|^# *DB_PORT=.*|DB_PORT=3306|" \
        -e "s|^# *DB_DATABASE=.*|DB_DATABASE=${MYSQL_DATABASE}|" \
        -e "s|^# *DB_USERNAME=.*|DB_USERNAME=${MYSQL_USER}|" \
        -e "s|^# *DB_PASSWORD=.*|DB_PASSWORD=${MYSQL_PASSWORD}|" \
        .env
fi

if ! grep -q "^APP_KEY=base64" .env; then
    echo "==> Generating app key"
    php artisan key:generate --force
fi

echo "==> Waiting for the database..."
until php artisan db:show > /dev/null 2>&1; do
    sleep 2
done

echo "==> Running migrations"
php artisan migrate --force

chown -R www-data:www-data storage bootstrap/cache || true

echo "==> Starting Apache"
exec apache2-foreground
