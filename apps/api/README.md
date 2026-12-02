# NEXORA API

Laravel 12 JSON API for NEXORA. The API owns Discord OAuth, player profiles, linked game-account records, event registration rules, organizer authorization, and audit records.

## Setup

The repository includes Laravel application files, Composer manifests, migrations, tests, and a Docker deployment configuration. For a fresh local setup, run `bootstrap.ps1` on Windows or `bootstrap.sh` on macOS/Linux from the repository root; the scripts merge the Laravel skeleton and apply local `.env` defaults. See the root [README](../../README.md) and [Deployment guide](../../DEPLOYMENT.md) for prerequisites, PostgreSQL, Discord OAuth, and the same-origin frontend proxy.

Copy/configure only local environment values in `.env`; do not commit credentials. Apply migrations with `php artisan migrate`.

## Useful commands

```powershell
php artisan migrate
php artisan test
php artisan serve
php artisan nexora:make-admin <discord-username>
php artisan nexora:make-admin <discord-username> --revoke
```

The default PHPUnit configuration uses in-memory SQLite and blocks unsafe database targets. `phpunit.pgsql.xml` is available for a dedicated PostgreSQL test database.

## Further reference

- [API endpoints and payloads](../../docs/API.md)
- [Database schema](../../docs/DATABASE.md)
- [Architecture](../../docs/ARCHITECTURE.md)
- [Feature status](../../docs/FEATURES.md)
- [Security controls and limitations](../../SECURITY.md)

The API routes are in `routes/api.php` and `routes/web.php`; migrations are under `database/migrations`; feature tests are under `tests/Feature`.
