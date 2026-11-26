# Architecture

## Layout
```
nexora/
├── apps/
│   ├── web/                 React + Vite + TS + Tailwind (Render Static Site)
│   │   └── src/
│   │       ├── app/         router
│   │       ├── design/      primitives, logo (design system)
│   │       ├── layouts/     PublicLayout, OverlayLayout
│   │       ├── pages/       route-level pages
│   │       ├── overlays/    OBS overlay routes
│   │       ├── data/        sample data (temporary)
│   │       └── features/    added per milestone (events, players, ...)
│   └── api/                 Laravel API (separate host)
│       └── app/Domain/
│           ├── Tournaments/{Core,Tft,League,Tactical}
│           └── {Events,Players,Teams,Registrations}
└── docs/
```

## Boundaries
- React talks to Laravel over HTTP. Laravel owns auth, authorization, business rules, and broadcasting.
- Discord OAuth2 (Socialite) then Sanctum SPA session. No Discord bot dependency.
- Reverb broadcasts public channels; OBS overlays subscribe read-only.
- Game rules live in per-game modules over a shared tournament core. TFT uses lobbies and placements, not brackets.
- Admin routes: middleware plus policies, DB transactions, and an `admin_audit_logs` row for every official change.

## Decisions fixed by the project spec
Hybrid access, website-only registration, admin-only tournament control, manual game lobbies, no required external game APIs, bot is a future integration.

## Milestone 01 decisions
- Tailwind v3 (stable), React Router v6 data router.
- Sample data isolated in one module and labelled in the UI.
- Overlay routes exist with a transparent shell but render nothing until real data exists (Milestone 07).
- Backend not scaffolded: PHP, Composer and PostgreSQL were absent in the build environment.

## Milestone 02: authentication and profiles
- **Flow:** SPA links to `API/auth/discord/redirect`. Laravel stores a random `state` in the session, sends the user to Discord (`identify` scope), verifies `state` on callback, exchanges the code server-side, upserts the user and profile in one transaction (retrying on unique-constraint races), logs the user into the session, and redirects to `FRONTEND_URL/account`.
- **Session:** Sanctum SPA cookie auth (`statefulApi`). No tokens in JavaScript. The frontend reads `GET /api/me`; writes send the `X-XSRF-TOKEN` header after `/sanctum/csrf-cookie`.
- **Same-origin proxy (supersedes the earlier "same registrable domain" rule):** the browser only talks to the frontend origin. In production the Render static site rewrites `/api/*`, `/auth/*`, `/sanctum/*` to the Laravel service (Render Web Service); in development Vite proxies them. Cookies are therefore host-only and first-party for the frontend hostname, and no custom domain is required for cookies to work. Direct browser calls to the API host are unsupported. `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and the Discord redirect URI must all use the public frontend hostname. See `DEPLOYMENT.md`.
- **Secrets:** `DISCORD_CLIENT_SECRET` exists only in `apps/api/.env`. The frontend has `VITE_API_URL` only.
- **Authorization:** `/api/me*` and logout use `auth:sanctum`; users can only touch their own rows (queries are scoped to `$request->user()`). `role` is not mass-assignable. The frontend `RequireAuth` guard is UX only.
- **Privacy:** Public profile output (`ProfileResource`) excludes Discord ID, role, and login data. Linked game accounts are shown publicly by design and are self-reported (`is_verified` stays false until an official API can verify them).
- **Avatar:** Synced from Discord on every login. Custom uploads need S3-compatible storage and are deferred.
- **Region and game lists** are duplicated in `apps/api/config/nexora.php` and `apps/web/src/lib/constants.ts`; keep in sync.

## Visual identity change (Nov 2026)
Theme changed from dark graphite/crimson to anime-pastel (Sakuga VFX-derived). No architecture, API, or behaviour changes. See `docs/DESIGN.md`. `AngularPanel` was renamed `Panel`, and `cut-*` shape classes were replaced by `pop`.

## Effects layer (Nov 2026)
`src/features/sakuga/` loads vendored Sakuga VFX components on demand inside `PublicLayout` only. Overlay and (future) admin layouts never load them. See `docs/DESIGN.md`.

## Deployment hardening (Nov 2026)
Added: named database-backed rate limiters (`config/ratelimits.php`, `AppServiceProvider`), proxy-safe client-IP resolution (`App\Support\ClientIp`, `ResolveClientIp`), security headers middleware, `/api/health`, a Dockerfile for the API, `render.yaml` recording both Render services, and `scripts/verify-deployment.mjs`. The frontend no longer has `VITE_API_URL`. See `SECURITY.md` and `DEPLOYMENT.md`.

## Milestone 3: events and registration (backend)
- **Rules live in one framework-free class** (`App\Support\RegistrationRules`): what a player or admin may do, the waitlist and slot logic, check-in timing. It has no database or framework dependency, so it is unit-tested exhaustively. `EventRegistrationService` applies it inside transactions that lock the event row; refusals are `RuleViolation` exceptions rendered as JSON with the right status.
- **Registration is individual.** Teams, duos and lobbies belong to Milestones 4-5 and are assigned by organizers.
- **Administrators:** the `users.role` column, granted only by `php artisan nexora:make-admin` (no HTTP route). `/api/admin/*` sits behind `auth:sanctum` + the `admin` middleware (role read from the database per request) + a per-admin rate limit. Every admin change is written to `admin_audit_logs`.
- **Public vs private:** the public API exposes counts and only registered/checked-in players (public profile fields). Pending, waitlisted and declined players, Discord names and in-game names are visible to administrators only.
- **Time:** stored in UTC (`timestamptz`, connection forced to UTC), sent as ISO 8601, displayed in the visitor's local time.

## Hosting (Nov 2026, current)
Render Web Service (Docker, Laravel API) + Render Static Site (React, with rewrites and security headers) + Supabase PostgreSQL. This replaced the earlier Vercel + Neon plan. The architecture is unchanged: same-origin proxying, cookie sessions, database-backed sessions/cache/rate limits. See `DEPLOYMENT.md`.
