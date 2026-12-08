#!/bin/sh
# Container start: fill APP_URL/APP_KEY for a demo host, migrate, then serve.
set -e
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost:8080}}"
if [ -z "$APP_KEY" ]; then
    # No key provided: make one for this container. The SQLite file is per-container too, so nothing is lost.
    APP_KEY="$(php artisan key:generate --show)"
    export APP_KEY
fi
touch database/database.sqlite
php artisan migrate --force
php artisan optimize
exec frankenphp php-server --root public --listen ":${PORT:-8080}"
