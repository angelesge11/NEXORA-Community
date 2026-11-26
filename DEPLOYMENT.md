# Deploying NEXORA (Render + Supabase, free tiers)

> **Status:** deployed and working, confirmed by the owner: real Discord login end to end on Render, with `scripts/verify-deployment.mjs` run against the live site. Things still worth re-checking are listed in "Verification status" at the end.

## 1. Architecture and why cookies work

```
Browser ──► https://<site>.onrender.com        (Render Static Site: the ONLY address the browser talks to)
              ├─ static React app (SPA fallback)
              └─ rewrites /api/*, /auth/*, /sanctum/*  ──►  https://<api>.onrender.com (Render Web Service, Laravel)  ──►  Supabase PostgreSQL
```

The browser never contacts the API host. The static site forwards three path prefixes server-side, so every request is **same-origin** and the session cookie Laravel sets is stored as a **host-only first-party cookie for the website's hostname**.

**Requirements this places on you:**
- Direct browser calls to the API hostname are unsupported (the session cookie would not apply).
- Cookies must have no `Domain` attribute (`SESSION_DOMAIN` unset), `Secure`, `HttpOnly`, `SameSite=Lax`. `SESSION_COOKIE=__Host-nexora_session` pins the cookie to the exact host.
- `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and the Discord redirect URI must all use the **website** hostname.
- Discord allows only exact redirect URIs, so login works on **one hostname**.
- This relies on the static site's rewrites forwarding `Set-Cookie` and `302` responses unchanged. `npm run verify:deployment` checks it against the live site.

## 2. Accounts and prerequisites
GitHub repository, Render, Supabase, a Discord application. Locally: Node 18+, PHP 8.3+, Composer 2, PostgreSQL (see section 7). **Commit `apps/api` after bootstrapping** (it needs `composer.json` and `composer.lock`) and never commit `vendor/`, `node_modules/` or any `.env` except the `*.example` templates.

## 3. Deployment sequence
Nothing deploys automatically (auto-deploy is off for the API).

### 3.1 Supabase (database)
1. Create a project in **Singapore** (closest to Render's `singapore` region). Choose a database password of **letters and numbers only**: symbols such as `@` or `#` break connection strings unless URL-encoded.
2. Click **Connect** → the **Direct / Connection string** tab → choose **Session pooler**. The host contains `pooler.supabase.com`, the port is **5432** and the username looks like `postgres.<project-ref>`. Do **not** use the "Direct connection" string (IPv6-only on the free plan, which Render's free tier cannot reach) or the Transaction pooler (port 6543).
3. Create the tables **once, from your own machine**, with a temporary env file (Git ignores `.env.*`):
```powershell
cd apps\api
notepad .env.supabase     # contents below; DELETE this file afterwards
```
```
APP_NAME=NEXORA
APP_ENV=supabase
APP_DEBUG=true
DB_CONNECTION=pgsql
DB_URL='postgresql://postgres.PROJECTREF:PASSWORD@HOST.pooler.supabase.com:5432/postgres'
DB_SSLMODE=require
SESSION_DRIVER=array
CACHE_STORE=array
```
```powershell
php artisan config:clear
# Prove you are talking to Supabase (a local DB would say "windows"; Supabase says "linux"):
php artisan tinker --env=supabase --execute="echo DB::selectOne('select current_database() as d')->d . ' | ' . substr(DB::selectOne('select version() as v')->v, 0, 70);"
php artisan migrate --env=supabase --force
Remove-Item .env.supabase
```
Never run `migrate:fresh`, `migrate:reset` or `db:wipe` against a hosted database. `php artisan db:show` is **not** a reliable check: it prints the configured host (`127.0.0.1` by default), and prints the connection URL **including the password**.

4. **Lock down Supabase's public Data API.** Supabase exposes every table in the `public` schema over a REST API by default. NEXORA never uses it, and `sessions`/`users` hold login data, so enable row-level security on every table (Laravel connects as the `postgres` role, which bypasses it). In the SQL Editor:
```sql
do $$
declare r record;
begin
  for r in select tablename from pg_tables where schemaname = 'public' loop
    execute format('alter table public.%I enable row level security', r.tablename);
  end loop;
end $$;

select tablename, rowsecurity from pg_tables where schemaname = 'public' order by 1;   -- every row must say true
```
**Repeat this after every migration that adds tables.**

5. Free-plan note: Supabase may pause a project after a period of inactivity, and you resume it from the dashboard. Check Supabase's current limits.

*Using Neon instead:* use the **direct** connection string (host without `-pooler`) with `?sslmode=require` (remove `&channel_binding=require`). A pooled Neon connection produced `current transaction is aborted` errors on the database cache table during testing; the root cause was not established.

### 3.2 Discord Developer Portal
OAuth2 → copy the **Client ID**, use **Reset Secret** to get the **Client Secret** (shown once; never paste it into chat or commit it). Under **Redirects** add `https://<site>.onrender.com/auth/discord/callback` (exact, no trailing slash) and `http://localhost:5173/auth/discord/callback` for local work, then **Save Changes**. Scope: `identify` only. No bot.

### 3.3 Render: API (Web Service)
New → Web Service → the repository. Language **Docker**, branch `main`, region **Singapore**, **Root Directory `apps/api`**, instance **Free**, **Health Check Path `/up`**, Auto-Deploy **No**. Add the variables from section 4 by hand in the dashboard (never in the repository). Generate the key with `php artisan key:generate --show`. The container refuses to start if a required variable is missing (the log says which) or if `APP_DEBUG` is true.
Check: `https://<api>.onrender.com/api/health` returns `{"status":"ok"}` (the first request after idle can take up to a minute).

### 3.4 Render: website (Static Site)
New → Static Site → the repository. Root Directory `apps/web`, Build Command `npm ci && npm run build`, Publish Directory `dist`.

**Redirects/Rewrites** (order matters; the SPA fallback is last):

| Source | Destination | Action |
|---|---|---|
| `/api/*` | `https://<api>.onrender.com/api/*` | Rewrite |
| `/auth/*` | `https://<api>.onrender.com/auth/*` | Rewrite |
| `/sanctum/*` | `https://<api>.onrender.com/sanctum/*` | Rewrite |
| `/*` | `/index.html` | Rewrite |

**Headers** for path `/*`: `Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https://cdn.discordapp.com; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'`, plus `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, `Strict-Transport-Security: max-age=31536000; includeSubDomains`. (`render.yaml` records the same configuration.) The static site needs **no environment variables**; never put a secret in a `VITE_*` variable.

### 3.5 Connect the two
Set `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and `DISCORD_REDIRECT_URI` on the **API** service to the **website** hostname (section 4), save, and wait for the API to be Live again (values are read at startup). Add the callback URL in the Discord portal.

### 3.6 Verify
```powershell
cd apps\web
node scripts\verify-deployment.mjs https://<site>.onrender.com     # expect 22/22
```
Then a real login, edit your profile, sign out. Then the **rate-limit hop test** (section 6).

### 3.7 Milestone 3: new tables and your first administrator
**New tables.** Milestone 3 adds `events`, `event_registrations` and `admin_audit_logs`. Create them in the hosted database exactly like the first migration (temporary `.env.supabase` file, the `tinker` check that proves you are on the hosted server, then `php artisan migrate --env=supabase --force`, then delete the file). The migrations **enable row-level security on the new tables themselves** (PostgreSQL only), so the manual RLS step in 3.1 is no longer needed for them; the check query still works as a confirmation.

**Becoming an administrator.** There is deliberately no website button for this. Sign in once on the live site, then run on your own computer, pointing at the hosted database the same way as for migrations:
```powershell
php artisan nexora:make-admin YOUR_DISCORD_USERNAME --env=supabase
php artisan nexora:make-admin YOUR_DISCORD_USERNAME --revoke --env=supabase   # to remove it again
```
Use the Discord *username* (not the display name). Every grant and revoke is written to the audit log.

## 4. Environment variables (Render dashboard only)
**API service**

| Variable | Value | Secret |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | no |
| `APP_NAME` | `NEXORA` | no |
| `APP_KEY` | `php artisan key:generate --show` output | **yes** |
| `APP_URL`, `FRONTEND_URL` | `https://<site>.onrender.com` (no trailing slash) | no |
| `SANCTUM_STATEFUL_DOMAINS` | `<site>.onrender.com` (host only) | no |
| `DB_CONNECTION` / `DB_SSLMODE` | `pgsql` / `require` | no |
| `DB_URL` | Supabase **Session pooler** string | **yes** |
| `DISCORD_CLIENT_ID` | from the portal | no |
| `DISCORD_CLIENT_SECRET` | from the portal | **yes** |
| `DISCORD_REDIRECT_URI` | `https://<site>.onrender.com/auth/discord/callback` | no |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` / `database` / `sync` | no |
| `SESSION_LIFETIME` | `120` | no |
| `SESSION_SECURE_COOKIE` / `SESSION_SAME_SITE` | `true` / `lax` | no |
| `SESSION_COOKIE` | `__Host-nexora_session` | no |
| `SESSION_DOMAIN` | leave unset | no |
| `TRUSTED_PROXY_HOPS` | `1` (verify, section 6) | no |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` | no |
| `RATE_LIMIT_*` | optional overrides (`RATE_LIMIT_REGISTRATION` 10/min per user, `RATE_LIMIT_ADMIN` 60/min per admin) | no |

**Static site:** none.

## 5. Free-tier limitations
- **Render API (free)** sleeps after ~15 minutes idle; the next request can take **30-60 s**. The static site does not sleep. The filesystem is ephemeral (nothing important is stored locally). No shell/SSH.
- **Supabase (free)** may pause inactive projects, and has storage/compute caps.
- Rate limiting and sessions use the database, adding a write per request.

## 6. Rate limits
Per minute, adjustable by env var (the API restarts when you save):

| Scope | Default | Variable | Keyed by |
|---|---|---|---|
| General API | 60 | `RATE_LIMIT_API` | IP |
| OAuth start / callback | 10 / 10 | `RATE_LIMIT_OAUTH_START` / `_CALLBACK` | IP |
| Profile updates | 10 | `RATE_LIMIT_PROFILE` | user ID |
| Game account updates | 10 | `RATE_LIMIT_GAME_ACCOUNTS` | user ID |
| Logout | 10 | `RATE_LIMIT_LOGOUT` | user ID |

API clients get `429` JSON `{message, code:"rate_limited", retry_after}`; a browser mid-OAuth is redirected to `/sign-in?error=rate_limited`.

**`TRUSTED_PROXY_HOPS`** is the number of rightmost `X-Forwarded-For` entries added by our own infrastructure. If it does not match the real chain, the code falls back to the proxy's address and **all visitors share one rate-limit bucket**. Test it on the live site: set `RATE_LIMIT_API=3`, wait for the API to be Live, open `/api/health` four times from your computer (the 4th must be 429), then once from a phone on **mobile data** (must work). If the phone is blocked too, the hop count is wrong. **Then set `RATE_LIMIT_API` back to `60` (or delete it).**

## 7. Local development (Windows PowerShell)
```powershell
# PostgreSQL installed locally. If psql is "not recognized", add it to this window's PATH:
$env:Path += ";C:\Program Files\PostgreSQL\16\bin"       # use your installed version number
psql -U postgres -c "CREATE USER nexora WITH PASSWORD 'choose-a-password';"
psql -U postgres -c "CREATE DATABASE nexora OWNER nexora;"
psql -U postgres -c "CREATE DATABASE nexora_test OWNER nexora;"

# Backend
powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1
cd apps\api
notepad .env            # DB_PASSWORD, DISCORD_CLIENT_ID, DISCORD_CLIENT_SECRET
php artisan migrate
php artisan test                                         # in-memory SQLite, cannot touch your real database
php artisan test --configuration=phpunit.pgsql.xml       # PostgreSQL database nexora_test (exercises CHECK constraints)
php artisan serve                                        # http://127.0.0.1:8000

# Frontend (second window)
cd apps\web
npm install
npm test; npm run typecheck; npm run build
npm run dev                                              # open http://localhost:5173 (never :8000)
```
Windows needs a CA bundle for PHP to call Discord over HTTPS: download `https://curl.se/ca/cacert.pem`, then in `php.ini` set `curl.cainfo` and `openssl.cafile` to its path and restart `php artisan serve`. The tests use `RefreshDatabase`; `phpunit.xml` and `tests/bootstrap.php` refuse to run against anything except in-memory SQLite or a `*_test` PostgreSQL database.

## 8. Troubleshooting
| Symptom | Likely cause |
|---|---|
| Discord: "Invalid OAuth2 redirect_uri" | The portal entry is not an exact match for `DISCORD_REDIRECT_URI` (trailing slash, `http`, leftover placeholder, or not saved) or the API has not restarted since the change |
| `verify-deployment` fails only "redirect_uri is the public callback URL" | The API still holds the previous hostname |
| Render: `DB_URL is not set` | Variable missing, misnamed, or empty |
| Deploy log shows a Laravel error page with stack traces | `APP_DEBUG` is on; set it to `false` |
| `cURL error 60: unable to get local issuer certificate` (local) | PHP has no CA bundle; see section 7 |
| `current transaction is aborted` | Seen on a pooled Neon connection; use a direct/session-pooler string and check the **first** error for that request in the logs |
| Host `127.0.0.1` in `db:show` | Normal; `DB_HOST` is the default. Use the `tinker` check in 3.1 |
| Pasting `Read-Host` input fails in PowerShell | Run that line alone, or use the temporary `.env.*` file method |
| `?error=state_invalid` after Discord | Session cookie not stored/sent: check `Set-Cookie` passes the proxy, `SESSION_SECURE_COOKIE`, `SESSION_DOMAIN` unset, and that you used the website hostname |
| `419` on saves | CSRF cookie missing, or `SANCTUM_STATEFUL_DOMAINS` is not exactly the website host |
| Everyone gets `429` quickly | `TRUSTED_PROXY_HOPS` wrong (shared bucket); see section 6 |
| 502/504 or a long first load | Free API waking up; retry after about a minute |
| Static site build fails with `ERESOLVE` | A dependency range allows a Vite version that `@vitejs/plugin-react` does not support; keep Vite within its peer range (Vite 7 with plugin-react 4.7) and commit `package-lock.json` |
| A fix works locally but not on Render | Check the build log's commit hash: it must be your newest commit, and the change must be committed from the right folder |
| Config changes ignored | Config is cached at start; redeploy/restart |
| Event times are hours off (local PostgreSQL) | Times are stored in UTC and the app forces the connection to UTC; if you see this, check that `database.connections.pgsql.timezone` is not overridden |
| `403 Forbidden` on `/api/admin/*` | The signed-in user is not an administrator (`nexora:make-admin`); the role is checked in the database on every request |

## 9. Verification status
Confirmed by the owner on the live deployment: real Discord login, profile editing, and sign-out; the verification script (21/22 before the callback host was updated; all passing was reported afterwards). Backend tests: 51/51 on SQLite and on PostgreSQL. **Not yet confirmed:** the phone/mobile-data rate-limit hop test (section 6) and the Supabase row-level-security step, if you switched databases and have not run it. See `SECURITY.md`.
