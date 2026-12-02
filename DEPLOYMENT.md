# Deployment

This guide documents the repository's Render-oriented deployment configuration. `render.yaml` is a reference blueprint; it does not prove that matching services currently exist or are live. Verify the target deployment before treating it as production-ready.

## Production topology

```text
Browser
  └── Render Static Site (React SPA; one public website origin)
        ├── /api/*, /auth/*, /sanctum/* ── rewrite ──► Render Docker Web Service (Laravel)
        └── remaining paths ── SPA fallback ──► /index.html
                                                    │
                                                    └── PostgreSQL
Laravel ── server-side OAuth code flow ──► Discord
```

The browser uses the website origin for API and OAuth callback paths. This supports a host-only first-party session cookie. Do not configure frontend JavaScript to call the API hostname directly.

The API container is built from `apps/api/Dockerfile` using PHP 8.3, Apache, Composer 2, and PostgreSQL PDO. `apps/api/docker/entrypoint.sh` checks required runtime configuration and refuses to start with debug mode enabled. It does not run migrations. The static build comes from `apps/web` and publishes `dist/`.

## Prerequisites and service configuration

For the Render reference setup:

1. Create a PostgreSQL database and a Discord OAuth2 application.
2. Create an API Web Service from this repository using Docker and root directory `apps/api`; configure `/up` as its health check.
3. Create a Static Site with root directory `apps/web`, build command `npm ci && npm run build`, and publish directory `dist`.
4. Configure the static-site rewrites in this order:

   | Source | Destination | Action |
   |---|---|---|
   | `/api/*` | `https://<api-host>/api/*` | Rewrite |
   | `/auth/*` | `https://<api-host>/auth/*` | Rewrite |
   | `/sanctum/*` | `https://<api-host>/sanctum/*` | Rewrite |
   | `/*` | `/index.html` | Rewrite (last) |

5. If using `render.yaml` to recreate services, review its hard-coded API rewrite destination and replace it with the API hostname for the new deployment. Treat the file as a reference and review every proposed change before applying it.
6. Configure HTTPS and the frontend response headers to match the policy recorded in `render.yaml` (CSP, HSTS, `nosniff`, frame denial, referrer policy, and permissions policy).

## API environment

Set secrets in the hosting provider's secret environment configuration. Never commit `.env` files, put credentials in `render.yaml`, or define secrets as `VITE_*` variables.

| Variable | Production guidance |
|---|---|
| `APP_NAME` | `NEXORA` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false`; the container refuses to start when it is truthy |
| `APP_KEY` | Generate with `php artisan key:generate --show`; store the generated value as a secret |
| `APP_URL` | Public website URL, including `https://`, no trailing slash |
| `FRONTEND_URL` | Same public website URL; used for redirects and CORS configuration |
| `SANCTUM_STATEFUL_DOMAINS` | Public website hostname only, without scheme or path |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | PostgreSQL connection URL. Include `?sslmode=require` for TLS and URL-encode special characters in credentials. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Alternative component-based PostgreSQL connection settings when not using `DB_URL` |
| `DISCORD_CLIENT_ID` | Discord application client ID |
| `DISCORD_CLIENT_SECRET` | Discord application client secret; secret value |
| `DISCORD_REDIRECT_URI` | Exact public callback URL: `https://<website-host>/auth/discord/callback` |
| `SESSION_DRIVER` | `database` |
| `SESSION_LIFETIME` | `120` minutes by default |
| `SESSION_COOKIE` | `__Host-nexora_session` for the HTTPS host-only cookie |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_SAME_SITE` | `lax` |
| `SESSION_DOMAIN` | Leave unset for a host-only cookie |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `sync` |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stderr`, `warning` are the values in `render.yaml` |
| `TRUSTED_PROXY_HOPS` | Set to the actual trusted proxy chain length; `render.yaml` currently specifies `1`, which must be verified for the deployed route |
| `RATE_LIMIT_API` | Optional requests/minute override; default `60` |
| `RATE_LIMIT_OAUTH_START`, `RATE_LIMIT_OAUTH_CALLBACK` | Optional per-IP overrides; default `10` each |
| `RATE_LIMIT_PROFILE`, `RATE_LIMIT_GAME_ACCOUNTS`, `RATE_LIMIT_LOGOUT`, `RATE_LIMIT_REGISTRATION` | Optional per-user overrides; default `10` each |
| `RATE_LIMIT_ADMIN` | Optional per-admin override; default `60` |

**Database TLS configuration caveat:** `DB_SSLMODE` appears in the environment examples and `render.yaml`, but `apps/api/config/database.php` does not read it; the PostgreSQL config currently hard-codes `sslmode` to `prefer`. To require TLS with the current code, put `sslmode=require` in the `DB_URL` query string. Confirm this configuration behavior before relying on `DB_SSLMODE`.

For local development, `apps/api/.env.example` is the variable-name reference. The bootstrap script creates/applies local defaults; provide local PostgreSQL and Discord credentials in the ignored `apps/api/.env`.

The Vite-only `API_ORIGIN` variable changes the development proxy target and defaults to `http://127.0.0.1:8000`. It is not a production frontend setting. The app has no `VITE_API_URL`.

## Database setup and migrations

Run migrations from a trusted machine or controlled deployment task pointed at the intended database:

```powershell
Set-Location apps\api
php artisan migrate --force
```

Do not run `migrate:fresh`, `migrate:reset`, or `db:wipe` against a hosted database. Confirm the active connection before applying migrations; never print connection URLs or passwords into logs or shared terminals.

For Supabase, use a PostgreSQL connection endpoint reachable from the API host, require TLS in the connection URL, and secure the Supabase Data API. The migrations enable row-level security on `events`, `event_registrations`, and `admin_audit_logs` for PostgreSQL, but not every table. If the `public` schema is exposed through Supabase's Data API, enable RLS on all exposed tables and verify the result after migrations. Laravel's database role should have only the access needed by the application; database-owner roles bypass RLS.

To grant organizer access, the user must sign in once, then an operator with authorized database access runs:

```powershell
php artisan nexora:make-admin <discord-username>
php artisan nexora:make-admin <discord-username> --revoke
```

There is no web-based role grant flow. The command records grant/revoke operations in the audit log.

## Discord OAuth configuration

In the Discord Developer Portal, register the exact redirect URI:

```text
https://<website-host>/auth/discord/callback
```

For local development, also register:

```text
http://localhost:5173/auth/discord/callback
```

Use the `identify` scope. Configure `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, and `DISCORD_REDIRECT_URI` on the API. Keep the public website hostname consistent with `APP_URL`, `FRONTEND_URL`, and `SANCTUM_STATEFUL_DOMAINS`. A mismatch in callback scheme, hostname, or trailing slash causes Discord to reject the OAuth redirect.

## Build, deploy, and verify

The web build and API container settings are defined in `apps/web/package.json`, `apps/api/Dockerfile`, and `render.yaml`. After deployment:

1. Confirm the API host responds to `/up`.
2. Confirm migrations were applied to the intended PostgreSQL database.
3. From `apps/web`, run the browser-facing smoke check against the public website:

   ```powershell
   node scripts\verify-deployment.mjs https://<website-host>
   ```

   or `npm run verify:deployment -- https://<website-host>`.
4. Manually test a real Discord login, profile load/update, logout, event listing, and an organizer-only route. The verifier does not complete a real OAuth login or prove all product flows.
5. Verify the trusted-proxy rate-limit behavior from separate networks. If `TRUSTED_PROXY_HOPS` is wrong, visitors may share one IP bucket or client IPs may be derived incorrectly.

The repository does not establish that the current live deployment is healthy. Use the smoke check and manual checks against the actual deployment before making that claim.

## Local test setup

On Windows PowerShell, create local PostgreSQL databases (adjust the installed PostgreSQL version/credentials as needed):

```powershell
psql -U postgres -c "CREATE USER nexora WITH PASSWORD 'choose-a-local-password';"
psql -U postgres -c "CREATE DATABASE nexora OWNER nexora;"
psql -U postgres -c "CREATE DATABASE nexora_test OWNER nexora;"
```

Then follow the root [README](README.md) to bootstrap and run the API/web apps. `php artisan test` uses in-memory SQLite. The PostgreSQL suite uses `phpunit.pgsql.xml` and a dedicated `nexora_test` database; do not point it at the local development database.

On Windows, PHP may need a CA bundle to reach Discord over HTTPS. Configure `curl.cainfo` and `openssl.cafile` in the active `php.ini` if PHP reports a certificate verification error.

## Troubleshooting

| Symptom | Check |
|---|---|
| `DB_URL is not set` or API container does not start | Confirm required environment names are set in the API service and the service restarted after changes. |
| PostgreSQL TLS failure | Ensure `DB_URL` includes `?sslmode=require`; `DB_SSLMODE` is not currently consumed by `config/database.php`. |
| OAuth `redirect_uri` error | Match the portal URI and `DISCORD_REDIRECT_URI` exactly, including HTTPS and path. |
| `state_invalid` after OAuth | Check that the session cookie is stored and sent through the frontend rewrite; confirm same host and cookie configuration. |
| `419` on write | Confirm `/sanctum/*` is proxied, the CSRF cookie is present, and the SPA sends `X-XSRF-TOKEN`. |
| `401` on protected API route | Sign in through the public website origin; the session cookie is host-specific. |
| `403` on `/api/admin/*` | Confirm the signed-in user was granted the admin role with `nexora:make-admin`. |
| `429` for unrelated visitors | Recheck `TRUSTED_PROXY_HOPS` and the rate-limit configuration from multiple networks. |
| `502` or slow first request | Check API service health/start logs and the database connection; some low-cost hosting plans sleep when idle. |
| Web build fails | Confirm Node/npm versions, run `npm ci` from `apps/web`, and inspect the build output. |

## Operational cautions

- The API hostname can be called directly unless infrastructure blocks it; same-origin proxying does not itself prevent direct API access.
- Hosted filesystem persistence is not required for current sessions/cache/rate limits, which are configured in PostgreSQL. Do not store important user uploads on an ephemeral container filesystem.
- Keep backups and test restore procedures for the production database.
- Review `SECURITY.md` for rate-limit, proxy, cookie, RLS, and credential-rotation guidance.
