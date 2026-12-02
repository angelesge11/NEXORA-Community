# Architecture

## System overview

NEXORA is a browser-based React single-page application backed by a Laravel JSON API. Laravel owns persistent data, authentication, validation, authorization, registration rules, and audit records. The web app renders routes and calls the API; it is not the authority for access control.

```mermaid
flowchart LR
    Browser[Browser]
    Web[React SPA<br/>Vite build]
    Proxy[Same-origin path proxy]
    API[Laravel 12 API]
    DB[(PostgreSQL)]
    Discord[Discord OAuth2]

    Browser --> Web
    Browser -->|/api, /auth, /sanctum| Proxy
    Proxy --> API
    API --> DB
    API <-->|authorization code and user identity| Discord
```

In development, Vite proxies `/api`, `/auth`, and `/sanctum` to `http://127.0.0.1:8000` by default. In the Render reference deployment, the static site's rewrite rules proxy those same paths to the API service. The browser therefore uses the website origin for API and session-cookie traffic. Direct browser requests to the API hostname are not the supported SPA flow.

## Applications and responsibilities

| Component | Location | Responsibility |
|---|---|---|
| Web application | `apps/web/src` | React Router routes, account and event UI, client-side navigation, same-origin HTTP requests |
| API | `apps/api/routes`, `apps/api/app` | JSON endpoints, request validation, business rules, auth and role checks, API resources |
| Persistence | `apps/api/database/migrations` | Relational schema, foreign keys, unique constraints, PostgreSQL-specific checks and selected RLS settings |
| Runtime configuration | `apps/api/config`, `apps/api/.env.example` | Database, session, Discord, game catalog, rate limits and app configuration |
| Deployment reference | `render.yaml`, `apps/api/Dockerfile` | Render service settings and API container build; `render.yaml` is a reference blueprint, not proof of deployed state |

## Authentication and authorization

1. The browser starts login at `GET /auth/discord/redirect` through the same-origin proxy.
2. Laravel stores a random OAuth `state` in the session and redirects to Discord using the `identify` scope.
3. The callback validates and consumes `state`, exchanges the authorization code server-side, fetches the Discord identity, and creates or updates the NEXORA user and profile.
4. Laravel regenerates the session ID and redirects the browser to the configured frontend.
5. The SPA calls `GET /api/me` to load the signed-in user. The browser holds the session cookie; JavaScript does not receive a bearer token.
6. State-changing SPA requests first obtain the Sanctum CSRF cookie and send `X-XSRF-TOKEN`.

All account routes use `auth:sanctum`. Player data mutations use the authenticated user from the request rather than an arbitrary user ID. The `RequireAuth` and `RequireAdmin` React components improve navigation UX only; Laravel remains responsible for authorization.

Organizer endpoints are grouped under `/api/admin` and protected by both `auth:sanctum` and the `admin` middleware. `EnsureAdmin` checks `users.role` from the database for every request. There is no HTTP endpoint to grant a role: `php artisan nexora:make-admin` is the supported grant/revoke path. Administrative event and registration actions, plus role changes, write to `admin_audit_logs`.

## Application workflows

### Player account

Discord login upserts the `users` row keyed by `discord_id`, refreshes Discord identity and avatar data, and creates a `player_profiles` row on first login. The player can edit their own profile and keep at most one linked game account per supported game. Public player resources intentionally omit Discord identifiers and roles.

### Event registration

Public event endpoints hide drafts. A signed-in player must have a linked account for the event's game before registering. The API checks registration windows and event status, then applies capacity, approval, waitlist, cancellation, and check-in rules in `RegistrationRules` and `EventRegistrationService`.

Registration writes run in a database transaction while locking the event row. This serializes slot allocation and waitlist promotions. Only `registered` and `checked_in` consume capacity. Public participant listings expose those participants and public profile fields; organizer endpoints expose registration states and organizer-only details.

### Organizer workflow

An organizer creates a draft event, edits its details, publishes or cancels it, and manages registration status. Event transitions and registration actions are validated on the server. Draft deletion is permitted; published events cannot be deleted through the API. Audit metadata records event and registration changes without storing credentials.

## Integrations and boundaries

- **Discord:** OAuth2 identity only (`identify`). The API exchanges the code and does not expose a Discord token to the browser. No Discord bot or community-management integration is present.
- **Game publishers:** no Riot, Steam, Ubisoft, or other game API is integrated. Linked game handles are user-entered and unverified.
- **Database:** PostgreSQL is the deployment target. SQLite is used by the default API test configuration. The database also backs sessions, cache, and rate-limit storage in the reference deployment.
- **Real-time:** no broadcasting server or live-match data pipeline is configured. The `/live` route is a placeholder.
- **Game events, teams, tournaments, and rankings:** only event registration currently exists. Tournament/bracket/match-result and team schemas and workflows are not present.

## Architecture decisions and constraints

- Use first-party session cookies with Sanctum SPA authentication rather than storing API tokens in browser storage.
- Keep OAuth secrets and API credentials in backend environment configuration, never in the Vite bundle.
- Use explicit JSON resources to control public and organizer response fields.
- Keep registration business rules in `App\Support\RegistrationRules`, separate from persistence operations in `App\Services\EventRegistrationService`.
- Use server-side transactions and row locks for capacity-sensitive registration changes.
- Keep `apps/api/config/nexora.php` game/region options aligned with `apps/web/src/lib/constants.ts`; they are maintained separately.
- No public API version prefix is implemented. Routes are currently under `/api`.

For endpoint detail see [API](API.md); for current feature scope see [Features](FEATURES.md).
