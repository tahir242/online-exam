#!/bin/sh
# Creates APP_KEY once and keeps it in the storage volume, so every service shares it and encrypted settings survive a rebuild.
set -e
key=/app/storage/app/private/docker-app.key
if [ ! -s "$key" ]; then
    php /app/artisan key:generate --show --no-ansi > "$key"
fi
APP_KEY=$(cat "$key")
export APP_KEY
exec "$@"
