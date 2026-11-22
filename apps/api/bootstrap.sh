#!/usr/bin/env bash
# Builds the Laravel app: fetches the skeleton, installs Sanctum, merges NEXORA's files on top (NEXORA wins),
# and applies local .env values. Needs PHP 8.3+, Composer 2, rsync, network access to packagist.org.
# Windows: use bootstrap.ps1 instead.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TMP="$(mktemp -d)"
composer create-project laravel/laravel:^12.0 "$TMP/app" --no-interaction
( cd "$TMP/app" && composer require laravel/sanctum --no-interaction )
rsync -a --ignore-existing "$TMP/app/" "$HERE/"
rm -rf "$TMP"

# dotenv keeps the FIRST definition of a key, so appending duplicates would be silently ignored.
# Replace existing (even commented-out) keys in place; append only when missing.
set_env() {
  local key="$1" raw="$2" file="$HERE/.env" esc
  esc="${raw//\\/\\\\}"; esc="${esc//&/\\&}"; esc="${esc//|/\\|}"   # escape only for the sed replacement
  if grep -Eq "^[#[:space:]]*${key}=" "$file"; then
    sed -i -E "s|^[#[:space:]]*${key}=.*|${key}=${esc}|" "$file"
  else
    printf '%s=%s\n' "$key" "$raw" >> "$file"
  fi
}
while IFS='=' read -r key val; do
  [[ -z "$key" || "$key" == \#* ]] && continue
  set_env "$key" "$val"
done < "$HERE/.env.nexora.example"

echo
echo "Done. Next: create the Postgres DB/user, set DB_PASSWORD and DISCORD_* in apps/api/.env, then:"
echo "  cd apps/api && php artisan migrate && php artisan test && php artisan serve"
