# Deploying NEXORA (Vercel + Render + Neon, free tiers)

> **Status:** this repo is *prepared* for deployment. Nothing here has been deployed or tested against real Vercel, Render, Neon or Discord accounts. Section 9 lists what has and has not been verified. Deploy manually and run the verification script (section 7).

## 1. Architecture and why cookies work

```
Browser ──► https://<your-app>.vercel.app      (the ONLY address the browser ever talks to)
              ├─ static React app (SPA fallback)
              └─ rewrites /api/*, /auth/*, /sanctum/*  ──►  Render (Laravel API)  ──►  Neon (PostgreSQL)
```

The browser never contacts Render. Vercel forwards those three path prefixes server-side, so every request is **same-origin** and the session cookie Laravel sets is stored as a **host-only first-party cookie for the Vercel domain**.

**Requirements this places on you (not assumptions):**
- The Vercel and Render default domains do **not** share a registrable domain and are **not** same-site with each other. That is fine *only because* the browser never talks to Render directly. Direct calls to `*.onrender.com` will not carry the session cookie and are unsupported.
- Cookies must have **no `Domain` attribute** (`SESSION_DOMAIN=null`), `Secure`, `HttpOnly`, `SameSite=Lax`. `SESSION_COOKIE=__Host-nexora_session` additionally pins the cookie to this exact host.
- `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and the Discord redirect URI must all use the **public Vercel hostname**.
- Discord only allows exact redirect URIs, so login works on **one hostname**. Vercel *preview* deployments (different hostnames) cannot sign in unless you add them to Discord and to `SANCTUM_STATEFUL_DOMAINS` yourself.
- A custom domain is optional but gives you a stable hostname.
- This depends on Vercel's external rewrites forwarding `Set-Cookie` and `302 Location` responses unchanged. That is expected behaviour but **unverified here**; `npm run verify:deployment` checks it on the real deployment.

## 2. Accounts and prerequisites
GitHub repo containing this project, Vercel, Render, Neon, and a Discord application. Locally: Node 18+, PHP 8.3+, Composer 2, PostgreSQL (see section 8).

**Commit `apps/api` after bootstrapping it** (`bootstrap.ps1` / `bootstrap.sh`) so it contains `composer.json` and `composer.lock`. Do not commit `vendor/` or `.env` (the Laravel `.gitignore` already excludes them). The Dockerfile fails with a clear message if `composer.lock` is missing.

## 3. Deployment sequence
Do these in order. Nothing deploys automatically (`autoDeployTrigger: off`).

### 3.1 Neon
1. Create a project (choose **Singapore / ap-southeast-1** to match Render's `singapore` region).
2. Copy **two** connection strings from the dashboard: **pooled** (host contains `-pooler`) for the running app, and **direct** (no `-pooler`) for migrations. Both need `?sslmode=require`.
3. Free-tier behaviour: compute autosuspends after ~5 minutes idle, so the first query after idle is slower. Sessions and rate limits are stored in the database, so any request wakes it.

### 3.2 Discord Developer Portal
1. Application → **OAuth2** → copy **Client ID**; reset/copy **Client Secret** (keep it out of git, chat, and screenshots).
2. **Redirects:** add `https://<your-app>.vercel.app/auth/discord/callback` (exact match) and, for local work, `http://localhost:5173/auth/discord/callback`.
3. NEXORA requests only the `identify` scope. No bot is needed.

### 3.3 Render (API)
1. Generate an app key locally: `php artisan key:generate --show` (from `apps/api`, after bootstrapping).
2. New **Web Service** from the repo → Runtime **Docker**, Root Directory `apps/api`, Dockerfile `./Dockerfile`, Instance **Free**, Region **Singapore**, Health Check Path `/up`, Auto-Deploy **Off**. (`render.yaml` encodes this; using it is optional.)
3. Set the environment variables from section 4.
4. Deploy manually. The container refuses to start if `APP_KEY`, `APP_URL`, `DB_URL` or Discord credentials are missing, or if `APP_DEBUG` is true in production.
5. **It does not run migrations.**

### 3.4 Migrations (manual, from your machine)
Render's free tier has no shell, so run them locally against Neon using the **direct** URL, only for this PowerShell session:
```powershell
cd apps\api
$env:DB_CONNECTION = "pgsql"; $env:DB_SSLMODE = "require"
$env:DB_URL = "postgresql://USER:PASSWORD@ep-xxxx.ap-southeast-1.aws.neon.tech/neondb?sslmode=require"   # DIRECT url
php artisan migrate:status
php artisan migrate --pretend      # read the SQL first
php artisan migrate --force
Remove-Item Env:DB_URL, Env:DB_CONNECTION, Env:DB_SSLMODE
```
Safety: create a **Neon branch** first as a snapshot, never run `migrate:fresh`/`migrate:reset`/`db:wipe` against production, and check that your shell is pointing at the intended database before `--force`.

### 3.5 Vercel (frontend)
1. Edit `apps/web/vercel.json`: replace `YOUR-RENDER-SERVICE.onrender.com` (3 places, same host) with your Render hostname and commit. **The build fails on Vercel if the placeholder remains** (`scripts/check-vercel-config.mjs`).
2. Import the repo → **Root Directory `apps/web`**, Framework Vite, Build `npm run build`, Output `dist`.
3. **No environment variables are needed**; the frontend contains no backend address or secret. Never put a secret in a `VITE_*` variable (they are public).
4. Deploy, then set the Render variables from section 4 to the final Vercel hostname and redeploy Render.

## 4. Environment variables (set in the dashboard, never committed)
**Render**

| Variable | Value | Secret |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | no |
| `APP_KEY` | output of `php artisan key:generate --show` | **yes** |
| `APP_URL`, `FRONTEND_URL` | `https://<your-app>.vercel.app` (no trailing slash) | no |
| `SANCTUM_STATEFUL_DOMAINS` | `<your-app>.vercel.app` (host only) | no |
| `DB_CONNECTION` / `DB_SSLMODE` | `pgsql` / `require` | no |
| `DB_URL` | Neon **pooled** URL | **yes** |
| `DISCORD_CLIENT_ID` | from the portal | no |
| `DISCORD_CLIENT_SECRET` | from the portal | **yes** |
| `DISCORD_REDIRECT_URI` | `https://<your-app>.vercel.app/auth/discord/callback` | no |
| `SESSION_DRIVER` / `CACHE_STORE` | `database` / `database` | no |
| `SESSION_SECURE_COOKIE` / `SESSION_SAME_SITE` | `true` / `lax` | no |
| `SESSION_COOKIE` | `__Host-nexora_session` | no |
| `SESSION_DOMAIN` | leave unset | no |
| `TRUSTED_PROXY_HOPS` | `1` (verify, see 6) | no |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `warning` | no |
| `RATE_LIMIT_*` | optional overrides (section 6) | no |

**Vercel:** none. **Local:** see `apps/api/.env.example`.

## 5. Free-tier limitations
- **Render free** sleeps after ~15 min idle; the next request can take **30-60 s** (Vercel may return 502/504 for that first request; retry). Wake it by opening `/api/health`. Filesystem is **ephemeral** (nothing is written locally that matters). Limited instance hours and no shell/SSH.
- **Neon free** autosuspends and has storage/compute caps. Rate-limit and session writes count towards usage.
- **Vercel hobby:** non-commercial use terms, bandwidth limits, and a request time limit on rewrites.
- Rate limiting uses the database cache: it adds a database write per request, but needs no Redis.

## 6. Rate limits
Per minute, adjustable with env vars (restart/redeploy to apply):

| Scope | Default | Variable | Keyed by |
|---|---|---|---|
| General API | 60 | `RATE_LIMIT_API` | IP |
| OAuth start / callback | 10 / 10 | `RATE_LIMIT_OAUTH_START` / `_CALLBACK` | IP |
| Profile updates | 10 | `RATE_LIMIT_PROFILE` | user ID |
| Game account updates | 10 | `RATE_LIMIT_GAME_ACCOUNTS` | user ID |
| Logout | 10 | `RATE_LIMIT_LOGOUT` | user ID |

API clients get `429` JSON `{message, code:"rate_limited", retry_after}`. A browser in the middle of OAuth is redirected to `/sign-in?error=rate_limited` instead of a raw JSON page.

**`TRUSTED_PROXY_HOPS` (important).** All traffic reaches Render from Vercel, so the TCP address is never the visitor. `1` means "skip the one rightmost `X-Forwarded-For` entry added by our own infrastructure and use the entry before it". If the chain differs, the code safely falls back to the proxy address, which makes **everyone share one bucket**. Verify after deploy: set `RATE_LIMIT_API=3`, request `/api/health` 4 times from your computer (4th should be 429), then from a phone on mobile data. If the phone is also blocked, the hop count is wrong; set it back to `60` afterwards.

## 7. Verify the deployment
```powershell
cd apps\web
node scripts\verify-deployment.mjs https://<your-app>.vercel.app
```
It checks the proxy, JSON/401 behaviour, no-store caching, session and XSRF cookie flags, the OAuth redirect (public callback URL, `identify` scope, state, no secret), CSRF refusal and the SPA fallback. It cannot complete a Discord login, so also: sign in for real, confirm `/api/me` shows your profile, edit it, and sign out.

## 8. Local development (Windows PowerShell)
```powershell
# PostgreSQL installed locally; create the database once
psql -U postgres -c "CREATE USER nexora WITH PASSWORD 'choose-a-password';" -c "CREATE DATABASE nexora OWNER nexora;"

# Backend (PHP needs: pdo_pgsql, pdo_sqlite, mbstring, openssl, fileinfo)
powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1
cd apps\api
notepad .env            # set DB_PASSWORD, DISCORD_CLIENT_ID, DISCORD_CLIENT_SECRET
php artisan migrate
php artisan test
php artisan serve       # http://localhost:8000

# Frontend (second window). Vite proxies /api, /auth, /sanctum to :8000
cd apps\web
npm install
npm test; npm run typecheck; npm run build
npm run dev             # http://localhost:5173  (always use this address, not :8000)
```
Open the app at `http://localhost:5173` only. In the Discord portal, add `http://localhost:5173/auth/discord/callback`.

## 9. What has been verified
See `SECURITY.md` ("Verification status") for the honest list. In short: frontend tests, typecheck, build, the client-IP unit tests, the Postgres constraints and the verification script (against mocks) were executed. The Laravel app, its feature tests, the Docker image, and everything on real Vercel/Render/Neon/Discord were **not**.

## 10. Troubleshooting
| Symptom | Likely cause |
|---|---|
| Discord: "Invalid OAuth2 redirect_uri" | Portal URI is not an exact match for `DISCORD_REDIRECT_URI` |
| Discord shows an error for first-time users | Remove the `prompt` parameter in `app/Services/DiscordOAuth.php::authorizeUrl` |
| Redirected back with `?error=state_invalid` | Session cookie not stored/sent: check `Set-Cookie` passes the proxy, `SESSION_SECURE_COOKIE`, `SESSION_DOMAIN` unset, and that you used the Vercel hostname |
| `419` on saves | CSRF cookie missing, or `SANCTUM_STATEFUL_DOMAINS` is not exactly the Vercel host |
| Signed in but `/api/me` is 401 | Same as above; `APP_URL` scheme/host mismatch |
| Everyone gets `429` quickly | `TRUSTED_PROXY_HOPS` wrong (shared bucket); see section 6 |
| 502/504 on first request | Render cold start; retry after ~1 minute |
| Page loads without fonts/effects | CSP in `vercel.json` blocking something: check the browser console |
| `SSL connection is required` / endpoint errors | Use `DB_URL` with `sslmode=require`; migrations need the **direct** URL |
| Config changes ignored | Config is cached at start: redeploy/restart the Render service |
| Build fails: "still uses the placeholder host" | Edit `apps/web/vercel.json` (section 3.5) |
