# NEXORA

**Play Together. Rise Together.**

NEXORA is a multi-game community platform for player profiles, linked game accounts, event discovery and registration, and organizer-managed events. The implemented game catalog includes League of Legends, Teamfight Tactics, VALORANT, Counter-Strike 2, and Rainbow Six Siege.

## What is implemented

- Discord OAuth sign-in and cookie-based sessions.
- Player profiles and public player directory.
- Self-reported game accounts for the supported games.
- Public event discovery, registration, waitlists, cancellation, and check-in.
- Organizer event management, registration decisions, and an audit log.
- A React single-page application and a Laravel JSON API.

Teams, tournament brackets, match results, leaderboards, live match updates, and notifications are not implemented. Several corresponding navigation pages are placeholders; see [Feature status](docs/FEATURES.md).

## Technology

| Area | Technology |
|---|---|
| Web | React 18, TypeScript, React Router, Vite, Tailwind CSS 3 |
| API | PHP 8.3 container, Laravel 12, Laravel Sanctum |
| Database | PostgreSQL for deployment; SQLite for the default automated API test run |
| Authentication | Discord OAuth2 `identify` scope, Laravel session cookies |
| Deployment reference | Render Static Site + Docker Web Service, with PostgreSQL; see [Deployment](DEPLOYMENT.md) |

The browser makes same-origin requests. Vite proxies `/api`, `/auth`, and `/sanctum` to the local Laravel server in development. Render's static-site rewrite rules provide the corresponding production proxy. No API URL or secret is embedded in the web build.

## Repository map

```text
apps/
  api/                 Laravel API, migrations, tests, Docker configuration
  web/                 React SPA, UI tests, Vite configuration
docs/
  API.md               HTTP API reference
  ARCHITECTURE.md      Runtime design and trust boundaries
  CONTRIBUTING.md      Local workflow and contribution guidance
  DATABASE.md          Schema created by migrations
  DESIGN.md            Web visual system
  FEATURES.md          Implemented and planned feature status
DEPLOYMENT.md          Render and local deployment setup
SECURITY.md            Security controls and known limitations
render.yaml            Render configuration reference
```

## Local development

### Prerequisites

- PHP 8.3 or later with the PostgreSQL PDO extension
- Composer 2
- PostgreSQL (for local development); a separate `nexora_test` database is needed for PostgreSQL-backed tests
- Node.js compatible with Vite 7 and npm
- Windows PowerShell, or a Unix-like shell with `rsync`
- Discord OAuth application credentials to test sign-in

### Backend

On Windows, from the repository root:

```powershell
powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1
```

On macOS/Linux, run `apps/api/bootstrap.sh`. The script provisions/merges the Laravel 12 skeleton and applies local defaults to `apps/api/.env`. Create a PostgreSQL role and database, then set `DB_PASSWORD` and the Discord credentials in that ignored local environment file. Do not commit it.

```powershell
Set-Location apps\api
php artisan migrate
php artisan test
php artisan serve
```

The API listens at `http://127.0.0.1:8000`. The default PHPUnit configuration forces tests to in-memory SQLite and refuses unsafe database targets. To run against PostgreSQL, create the dedicated `nexora_test` database and use `php artisan test --configuration=phpunit.pgsql.xml`.

### Web app

In a second terminal:

```powershell
Set-Location apps\web
npm ci
npm test
npm run typecheck
npm run build
npm run dev
```

Open `http://localhost:5173`. Browse through this origin rather than calling port 8000 directly; the Vite proxy forwards API, OAuth, and Sanctum paths to Laravel. `API_ORIGIN` can override the proxy target; it defaults to `http://127.0.0.1:8000`.

### Available scripts

| Directory | Command | Purpose |
|---|---|---|
| `apps/web` | `npm run dev` | Vite development server |
| `apps/web` | `npm test` | Run Vitest tests |
| `apps/web` | `npm run typecheck` | TypeScript project check |
| `apps/web` | `npm run build` | Type-check and create production assets in `dist/` |
| `apps/web` | `npm run preview` | Serve the built assets locally |
| `apps/web` | `npm run verify:deployment -- <site-url>` | Check deployment behavior against a website URL |
| `apps/api` | `php artisan test` | Run PHPUnit suite with in-memory SQLite |
| `apps/api` | `php artisan test --configuration=phpunit.pgsql.xml` | Run suite against the configured PostgreSQL test database |
| `apps/api` | `php artisan migrate` | Apply database migrations |
| `apps/api` | `php artisan nexora:make-admin <discord-username>` | Grant admin after that user has signed in |

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Database schema](docs/DATABASE.md)
- [API reference](docs/API.md)
- [Feature status](docs/FEATURES.md)
- [Deployment](DEPLOYMENT.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Security](SECURITY.md)
- [Design system](docs/DESIGN.md)

## Contributors and acknowledgments

No separate contributor roster is maintained; see the repository's Git history for authorship. NEXORA uses Laravel, React, Vite, Tailwind CSS, and other dependencies listed in the app manifests. The UI also includes vendored Sakuga VFX components; their license and attribution are in `apps/web/public/sakuga-vfx/`.
