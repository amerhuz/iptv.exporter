#!/bin/sh
set -e

cd /var/www/html

# Bind mounts (e.g. /DATA/AppData on ZimaOS) start empty and root-owned.
mkdir -p storage/app/private/json storage/logs
chown -R www-data:www-data storage/app/private storage/logs

# Config comes from container env vars (ZimaOS "Variables"); there is no .env file.
# Generate an app key for this run if none was provided.
if [ -z "$APP_KEY" ]; then
    APP_KEY="$(php artisan key:generate --show --no-ansi)"
    export APP_KEY
fi

exec "$@"
