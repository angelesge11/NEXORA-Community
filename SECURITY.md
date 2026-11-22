# Security

## Reporting
Please report vulnerabilities privately to the project owner (add a contact address here before going public). Do not open public issues for security problems.

## Model in one paragraph
Players sign in with Discord OAuth2 (`identify` scope only). Laravel runs the whole flow server-side, creates a Sanctum SPA cookie session, and the browser only ever talks to one origin (the Vercel app), which proxies `/api`, `/auth` and `/sanctum` to Laravel. There are no tokens in JavaScript and no Discord tokens are stored or returned.

## Controls
| Area | Control |
|---|---|
| OAuth | Random 40-char `state` in the server session, compared with `hash_equals`, **single-use** (pulled on callback). Code exchanged server-side; Discord access token is never stored, logged or sent to the browser. Denials and failures redirect to the frontend with a coded error, no details. |
| Session | `HttpOnly`, `Secure` (production), `SameSite=Lax`, host-only, `__Host-` prefixed cookie; session ID regenerated on login; session invalidated and CSRF token rotated on logout; stored in PostgreSQL. |
| CSRF | Sanctum stateful middleware enforces CSRF on every state-changing `/api` request; the SPA sends `X-XSRF-TOKEN`. |
| Authorization | Every account endpoint is behind `auth:sanctum` and scoped to `$request->user()`; there is no user-ID input to tamper with. `role` is not mass-assignable. Unauthenticated API calls get JSON `401`. |
| Validation | Form Requests with allowlisted fields, length limits, lowercase `[a-z0-9_]{3,24}` usernames (also a PostgreSQL CHECK), region allowlist, per-game Riot ID format. |
| Output | Public profiles use an explicit allowlist (`ProfileResource`): no Discord ID, role, tokens or login data. |
| SQL | Eloquent/bindings only; the one raw clause uses bound parameters and escapes `LIKE` wildcards. |
| Rate limiting | Database-backed (no Redis). See `DEPLOYMENT.md` section 6. Consistent JSON `429`. |
| Client IP | `X-Forwarded-For` is **not** trusted wholesale. IP is taken by counting `TRUSTED_PROXY_HOPS` entries from the right (`App\Support\ClientIp`, unit-tested); invalid or short chains fall back to the TCP peer. Only `X-Forwarded-Proto/Port` are trusted from the proxy. |
| Headers (API) | `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, CSP `default-src 'none'`, HSTS in production, `Cache-Control: no-store` on `/api`, `/auth`, `/sanctum`. |
| Headers (frontend) | CSP (`script-src 'self'`, styles allow `'unsafe-inline'` because React/Framer Motion and the Sakuga shadow DOM set inline styles), HSTS, `nosniff`, `DENY` framing. |
| Errors | `APP_DEBUG=false` enforced at container start in production; API errors are JSON without stack traces. |
| Secrets | Only in Render's dashboard / local `.env`. Frontend has none. `.env*` files other than examples are git-ignored. |
| Logging | Level `warning` to stderr; the app logs no request bodies, tokens or secrets. |
| Database | FKs with cascade, unique/check constraints, database-backed sessions and cache. |

## Audit findings fixed in this pass
1. **Bootstrap `.env` bug:** values were appended after the skeleton's, and dotenv keeps the *first* definition, so the app would silently have used SQLite. Now replaced in place (tested).
2. **Cross-site cookie design:** the frontend previously called an absolute API URL (needing CORS + same-site hosting). Replaced with same-origin relative URLs; `VITE_API_URL` removed.
3. **Rate limiting** was IP-only and could not tell users apart behind the proxy; added named limiters (IP and user), proxy-safe IP resolution, consistent 429s.
4. Added a PostgreSQL CHECK for usernames, security headers, no-store caching, health endpoint and a production-debug guard.

## Known limitations and residual risk
- **Origin bypass:** anyone who knows the Render URL can call the API directly, skip Vercel, and forge `X-Forwarded-For` to dodge per-IP limits (per-user limits are unaffected). Free tiers offer no private networking or shared-secret header injection. Mitigations: keep the Render URL out of public places (it is in `vercel.json`, which is in a public repo if the repo is public), and consider Cloudflare or a paid private service later.
- The OAuth `code`/`state` appear in the callback URL and may appear in hosting access logs; the code is single-use and short-lived.
- Linked game accounts are public and self-reported (`is_verified` is always false).
- Sessions last 120 minutes (configurable); there is no "log out everywhere" yet, no account deletion, and no admin role features yet.
- `prompt=none` in the Discord authorize URL is unverified with real credentials (see Troubleshooting).
- The CSP and cookie behaviour through Vercel's rewrites have not been observed in a real browser.

## Verification status (honest)
**Executed in the build environment:** frontend typecheck (clean), 27 frontend tests (pass), production build, PHP lint of every PHP file, 9 `ClientIp` unit tests under PHPUnit 9.6 (pass), PostgreSQL 16 constraint checks including the username CHECK and cascade (pass), the `.env` replacement logic, the Vercel config guard, and the deployment verifier against a good and a bad **mock** server.

**Written but NOT executed** (the sandbox cannot reach Packagist, so Laravel cannot be installed): all Laravel feature tests (`DiscordAuthTest`, `ProfileApiTest`, `RateLimitTest`, `SecurityTest`), the migrations, middleware and limiters running inside Laravel, `bootstrap.sh`/`bootstrap.ps1`, the Dockerfile and entrypoint, and `render.yaml`. **Not tested at all:** real Discord OAuth, Vercel rewrites, Render, Neon. Run `php artisan test` locally before deploying and treat any failure as a bug to fix.
