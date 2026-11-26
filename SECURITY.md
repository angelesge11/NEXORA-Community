# Security

## Reporting
Please report vulnerabilities privately to the project owner (add a contact address here before the project is made public). Do not open public issues for security problems.

## Model in one paragraph
Players sign in with Discord OAuth2 (`identify` scope only). Laravel runs the whole flow server-side and creates a Sanctum SPA cookie session. The browser only ever talks to one origin (the Render static site), which proxies `/api`, `/auth` and `/sanctum` to the Laravel API. There are no tokens in JavaScript and no Discord tokens are stored or returned.

## Controls
| Area | Control |
|---|---|
| OAuth | Random 40-char `state` in the server session, compared with `hash_equals`, **single-use**. Code exchanged server-side; the Discord access token is never stored, logged or sent to the browser. Failures redirect to the frontend with a coded error (network and TLS failures included) and log only the reason and HTTP status. |
| Session | `HttpOnly`, `Secure`, `SameSite=Lax`, host-only, `__Host-` prefixed cookie; session ID regenerated on login; session invalidated and CSRF token rotated on logout; stored in the database. |
| CSRF | Sanctum stateful middleware enforces CSRF on every state-changing `/api` request; the SPA sends `X-XSRF-TOKEN`. |
| Authorization | Every account endpoint is behind `auth:sanctum` and scoped to `$request->user()`; there is no user-ID input to tamper with. `role` is not mass-assignable. Unauthenticated API calls return JSON `401`, never a redirect. |
| Validation | Form Requests with allowlisted fields, length limits, lowercase `[a-z0-9_]{3,24}` usernames (also a PostgreSQL CHECK), region allowlist, per-game Riot ID format. |
| Admin | `/api/admin/*` requires a session **and** `users.role = admin`, checked in the database on every request (`EnsureAdmin`); the role can only be granted from the command line, never over HTTP, and is not mass-assignable. Every admin change is audit-logged. Non-admins get JSON `403`. |
| Output | Public event pages show counts and only registered/checked-in players; pending, waitlisted and declined players, Discord usernames and in-game names are admin-only. Public profiles use an explicit allowlist (`ProfileResource`): no Discord ID, role, tokens or login data. API 404s return a generic body (no internal class names). |
| SQL | Eloquent/bindings only; the one raw clause uses bound parameters and escapes `LIKE` wildcards. |
| Rate limiting | Database-backed (no Redis); see `DEPLOYMENT.md` section 6. Consistent JSON `429`. |
| Client IP | `X-Forwarded-For` is not trusted wholesale: the IP is found by counting `TRUSTED_PROXY_HOPS` entries from the right (`App\Support\ClientIp`, unit-tested). Invalid or short chains fall back to the proxy address. Only `X-Forwarded-Proto/Port` are trusted from the proxy. |
| Headers (API) | `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, CSP `default-src 'none'`, HSTS in production, `Cache-Control: no-store` on `/api`, `/auth`, `/sanctum`. |
| Headers (website) | Set in the Render static site (recorded in `render.yaml`): CSP (`script-src 'self'`; `style-src` allows `'unsafe-inline'` because React/Framer Motion and the Sakuga shadow DOM set inline styles), HSTS, `nosniff`, framing denied. |
| Errors | `APP_DEBUG=false` in production; API errors are JSON without stack traces. |
| Secrets | Only in the Render dashboard / local `.env`. The frontend contains none. `.env*` files other than the examples are git-ignored. |
| Logging | Level `warning` to stderr; no request bodies, tokens or secrets are logged. |
| Database | FKs with cascade, unique and CHECK constraints. **Supabase:** row-level security enabled on every `public` table so the platform's REST Data API cannot read them (Laravel connects as `postgres`, which bypasses RLS). Repeat after adding tables. |
| Test safety | Tests use `RefreshDatabase`, which wipes its database. `phpunit.xml` forces in-memory SQLite (or `phpunit.pgsql.xml` a `*_test` PostgreSQL database) and `tests/bootstrap.php` aborts on anything else. |

## Issues found and fixed during deployment
1. `.env` values were appended after the skeleton's and silently ignored (dotenv keeps the first definition); now replaced in place.
2. The frontend originally called an absolute API URL (needing cross-site cookies); replaced with same-origin relative URLs.
3. Tests could have run against the development database from `.env`; now forced to an isolated database with a guard.
4. A signed-out request with `Accept: text/html` caused a 500 (redirect to a non-existent login route); now a JSON 401.
5. API 404 bodies named the internal model class; now generic.
6. A network or TLS failure reaching Discord caused a raw 500; now a friendly redirect plus a log line.
7. A deployed server briefly ran with `APP_DEBUG` on and showed a debug page; the setting was fixed, and the entrypoint should refuse to start with it on (see below).

## Known limitations and residual risk
- **Origin bypass:** anyone who knows the API's Render hostname can call it directly, skip the static site, and forge `X-Forwarded-For` to dodge per-IP limits (per-user limits are unaffected). The hostname appears in `render.yaml`; keep the repository private. A paid private service or a CDN in front would close this.
- **Shared rate-limit bucket risk:** if `TRUSTED_PROXY_HOPS` does not match Render's real proxy chain, all visitors share one bucket. This has **not** been confirmed on the live site (see the hop test in `DEPLOYMENT.md`).
- The OAuth `code`/`state` appear in the callback URL and may appear in hosting logs; the code is single-use and short-lived.
- Linked game accounts are public and self-reported (`is_verified` is always false).
- Sessions last 120 minutes; there is no "log out everywhere", account deletion, or admin role yet.
- `prompt=none` in the Discord authorize URL: login works, so it is fine for existing users; first-time-user behaviour was not specifically tested.
- Hardening still recommended: make `docker/entrypoint.sh` refuse to start whenever `APP_DEBUG=true` (not only when `APP_ENV=production`).
- Debug pages, screenshots, logs and shell history can contain cookies, codes and connection strings. Never share them unredacted; reset any secret that was exposed.

## Verification status
**Confirmed (run by the owner or in the build environment):**
- Frontend: typecheck, 27 tests, and production build (at the time of writing; re-run after dependency changes).
- Backend: 51/51 tests on in-memory SQLite and on a real PostgreSQL database.
- The `ClientIp` unit tests, PostgreSQL constraint checks, the `.env` replacement logic, and the deployment verifier against mock servers.
- Live deployment: `verify-deployment.mjs` against the Render site (cookie flags, OAuth redirect, no-store caching, CSRF refusal, SPA routing, CSP header), and a real Discord login, profile edit, and sign-out.

**Not confirmed:** the mobile-data rate-limit test; the Supabase row-level-security step (run it if you have not); browser rendering of fonts and effects under the production CSP; behaviour after the free API has been idle for a long time with a login in progress.
