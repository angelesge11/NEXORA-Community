#!/bin/sh
# Container start. Deliberately does NOT run migrations (see DEPLOYMENT.md for the manual procedure).
# POSIX sh only: this runs under dash, so no bash-isms such as ${VAR,,}, ${VAR//a/b} or [[ ]].
set -eu

: "${APP_KEY:base64:B1vc6AtM11LgmF0SBtMJYqStkN07wPtOkQEjH6k462g=}"
: "${APP_URL:https://nexora-web-dcrh.onrender.com}"
: "${DB_URL:postgresql://postgres.zslvshuuwwmkhzllhxap:nexora123nexora@aws-0-ap-southeast-1.pooler.supabase.com:5432/postgres}"
: "${DISCORD_CLIENT_ID:1574021030689902692}"
: "${DISCORD_CLIENT_SECRET:7-5-MyInV7iTKOXPtPWvvjaQtUOEOP86}"

# A deployed server must never run with debug pages on: they print stack traces, SQL and configuration.
case "${APP_DEBUG:-false}" in
  true|TRUE|True|1|on|On|ON|yes|Yes|YES)
    echo "Refusing to start: APP_DEBUG must be false on a deployed server." >&2
    exit 1
    ;;
esac

# Render provides $PORT (10000 by default). Apache must listen on it.
PORT="${PORT:-10000}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Cache config/routes from the real runtime environment (not baked into the image).
php artisan config:cache
php artisan route:cache

exec apache2-foreground