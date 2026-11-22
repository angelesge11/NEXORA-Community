#!/bin/sh
# Container start. Deliberately does NOT run migrations (see DEPLOYMENT.md for the manual procedure).
set -eu

: "${APP_KEY:?APP_KEY is not set (generate one with: php artisan key:generate --show)}"
: "${APP_URL:?APP_URL is not set}"
: "${DB_URL:?DB_URL is not set (Neon connection string)}"
: "${DISCORD_CLIENT_ID:?DISCORD_CLIENT_ID is not set}"
: "${DISCORD_CLIENT_SECRET:?DISCORD_CLIENT_SECRET is not set}"

if [ "${APP_ENV:-}" = "production" ] && [ "${APP_DEBUG:-false}" != "false" ]; then
  echo "Refusing to start: APP_DEBUG must be false in production." >&2
  exit 1
fi

# Render provides $PORT (10000 by default). Apache must listen on it.
PORT="${PORT:-10000}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Cache config/routes from the real runtime environment (not baked into the image).
php artisan config:cache
php artisan route:cache

exec apache2-foreground
