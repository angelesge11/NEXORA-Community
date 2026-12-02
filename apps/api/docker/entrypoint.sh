#!/bin/sh
# Container start. Deliberately does NOT run migrations (see DEPLOYMENT.md for the manual procedure).
set -eu

require() {
  # $1 = variable name, $2 = hint for the person reading the log
  value=$(printenv "$1" || true)
  if [ -z "$value" ]; then
    echo "Refusing to start: $1 is not set. $2" >&2
    exit 1
  fi
}

require APP_KEY "Set a generated Laravel application key in the deployment environment."
require APP_URL "Set the public NEXORA website URL."
require DB_URL "Set the PostgreSQL connection URL in the deployment environment."
require DISCORD_CLIENT_ID "Set the Discord OAuth application client ID."
require DISCORD_CLIENT_SECRET "Set the Discord OAuth application client secret."

# A deployed server must never run with debug pages on: they print stack traces, SQL and configuration.
debug=$(printenv APP_DEBUG || true)
case "$debug" in
  true|TRUE|True|1|on|On|ON|yes|Yes|YES)
    echo "Refusing to start: APP_DEBUG must be false on a deployed server." >&2
    exit 1
    ;;
esac

# Render provides PORT (10000 by default). Apache must listen on it.
PORT=$(printenv PORT || true)
if [ -z "$PORT" ]; then
  PORT=10000
fi
sed -ri "s/^Listen .*/Listen $PORT/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:$PORT>/" /etc/apache2/sites-available/000-default.conf

# Cache config/routes from the real runtime environment (not baked into the image).
php artisan config:cache
php artisan route:cache

exec apache2-foreground
