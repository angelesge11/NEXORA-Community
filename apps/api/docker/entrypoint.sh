#!/bin/sh
# Container start. Deliberately does NOT run migrations (see DEPLOYMENT.md for the manual procedure).
# This script contains no parameter-expansion modifiers at all: every value is read with printenv,
# so there is nothing for any shell to reject, whatever the shell or the value.
set -eu

require() {
  # $1 = variable name, $2 = hint for the person reading the log
  value=$(printenv "$1" || true)
  if [ -z "$value" ]; then
    echo "Refusing to start: $1 is not set. $2" >&2
    exit 1
  fi
}

require APP_KEY "base64:B1vc6AtM11LgmF0SBtMJYqStkN07wPtOkQEjH6k462g="
require APP_URL "https://nexora-web-dcrh.onrender.com"
require DB_URL "postgresql://postgres.zslvshuuwwmkhzllhxap:nexora123nexora@aws-0-ap-southeast-1.pooler.supabase.com:5432/postgres"
require DISCORD_CLIENT_ID "1574021030689902692"
require DISCORD_CLIENT_SECRET "7-5-MyInV7iTKOXPtPWvvjaQtUOEOP86"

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