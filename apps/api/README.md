# NEXORA API (Laravel 12)

This folder holds NEXORA's backend files. The Laravel skeleton itself is added by `./bootstrap.sh`
(it could not be generated in the original build environment). Run `bootstrap.ps1` (Windows) or `bootstrap.sh`, then commit this folder (without `vendor/` or `.env`) before deploying. See the root README and `DEPLOYMENT.md`.

**Status: written and PHP-syntax-checked, but the Laravel app and its feature tests have not been executed.** Only the framework-free `ClientIp` unit tests have run (9 pass). Run `php artisan test` before trusting it.

| Endpoint | Auth | Purpose |
|---|---|---|
| `GET /auth/discord/redirect`, `GET /auth/discord/callback` | none (session) | Discord OAuth2 login |
| `GET /api/health` | none | Liveness (no database access) |
| `GET /up` | none | Laravel health check used by Render |
| `GET /api/me` | session | Current user and profile |
| `PATCH /api/me/profile` | session | Edit username, display name, bio, region |
| `PUT/DELETE /api/me/game-accounts/{game}` | session | Link/unlink game accounts |
| `POST /api/auth/logout` | session | Sign out |
| `GET /api/players`, `GET /api/players/{username}` | public | Directory and public profile |

Tests: `tests/Feature/DiscordAuthTest.php` (Discord HTTP calls faked with `Http::fake`) and `tests/Feature/ProfileApiTest.php`.

Also here: `Dockerfile` + `docker/` (Render), `.env.example`, `config/ratelimits.php` (limits via env), `app/Support/ClientIp.php` (trusted-hop IP resolution), `app/Http/Middleware/` (`ResolveClientIp`, `SecurityHeaders`).
Extra tests: `tests/Unit/ClientIpTest.php` (runs without Laravel: `phpunit --bootstrap <file requiring app/Support/ClientIp.php> tests/Unit/ClientIpTest.php`), `RateLimitTest`, `SecurityTest`.
