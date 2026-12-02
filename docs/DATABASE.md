# Database

## Technology and migration source

The schema is defined by Laravel migrations in `apps/api/database/migrations`. PostgreSQL is the deployment database and is required to exercise PostgreSQL-only `CHECK` constraints and row-level security behavior. The default PHPUnit setup uses an isolated in-memory SQLite database.

Apply migrations from `apps/api` with:

```powershell
php artisan migrate
```

The deployed container entrypoint intentionally does not run migrations. See [Deployment](../DEPLOYMENT.md) before applying them to a hosted database.

## Entity relationships

```mermaid
erDiagram
    USERS ||--o| PLAYER_PROFILES : has
    USERS ||--o{ GAME_ACCOUNTS : links
    USERS ||--o{ EVENT_REGISTRATIONS : submits
    EVENTS ||--o{ EVENT_REGISTRATIONS : accepts
    USERS o|--o{ EVENTS : creates
    USERS o|--o{ EVENT_REGISTRATIONS : decides
    USERS o|--o{ ADMIN_AUDIT_LOGS : performs

    USERS {
        bigint id PK
        string discord_id UK
        string role
    }
    PLAYER_PROFILES {
        bigint id PK
        bigint user_id FK,UK
        string username UK
    }
    GAME_ACCOUNTS {
        bigint id PK
        bigint user_id FK
        string game
    }
    EVENTS {
        bigint id PK
        string slug UK
        bigint created_by FK
        string status
    }
    EVENT_REGISTRATIONS {
        bigint id PK
        bigint event_id FK
        bigint user_id FK
        bigint decided_by FK
        string status
    }
    ADMIN_AUDIT_LOGS {
        bigint id PK
        bigint admin_id FK
        string subject_type
        bigint subject_id
    }
```

## Application tables

All application tables use Laravel-managed primary keys unless stated otherwise. Tables with timestamps use `created_at` and `updated_at` unless the list below describes a different timestamp arrangement.

| Table | Columns and constraints |
|---|---|
| `users` | `id`; unique `discord_id` (max 32); `discord_username` (64); nullable `discord_global_name` (64), `discord_avatar` (64), `last_login_at`; `role` (default `player`); remember token; timestamps. PostgreSQL check allows only `player` or `admin`. There is no email/password login schema. |
| `sessions` | `id` primary key; nullable indexed `user_id` (not a declared FK); nullable `ip_address` (45), `user_agent`; `payload`; indexed integer `last_activity`. Used by the database session driver. |
| `player_profiles` | `id`; unique `user_id` FK to `users` with cascade delete; unique `username` (max 24); `display_name` (40); nullable `bio` (280), `region` (8), `avatar_url`; timestamps. PostgreSQL check restricts usernames to 3–24 lowercase ASCII letters, digits, or underscores. |
| `game_accounts` | `id`; `user_id` FK to `users` with cascade delete; `game` (8); `account_name` (64); nullable `region` (8); `is_verified` (default false); timestamps. Unique `(user_id, game)` and index on `game`. PostgreSQL check restricts `game` to `lol`, `tft`, `val`, `cs2`, or `r6`. |
| `events` | `id`; unique permanent `slug` (80); `title` (120); nullable `description`; `game` (8), `mode` (16), `status` (default `draft`); timezone-aware `starts_at`, `registration_opens_at`, `registration_closes_at`; `check_in_minutes` (default 30); `capacity`; `requires_approval` (default false); nullable `created_by` FK to `users` with `SET NULL`; timestamps. Indexes on `(status, starts_at)` and `game`. PostgreSQL checks enforce supported game/status/mode combinations, capacity 1–1000, check-in 0–1440 minutes, and `opens < closes <= starts`. |
| `event_registrations` | `id`; `event_id` and `user_id` FKs with cascade delete; `status`; timezone-aware `queued_at`; nullable timezone-aware `checked_in_at`; nullable `decided_by` FK to `users` with `SET NULL`; timestamps. Unique `(event_id, user_id)`; indexes on `(event_id, status, queued_at)` and `user_id`. PostgreSQL check restricts statuses to `pending`, `registered`, `waitlisted`, `checked_in`, `cancelled`, and `rejected`. |
| `admin_audit_logs` | `id`; nullable `admin_id` FK to `users` with `SET NULL`; `action` (64); `subject_type` (32); nullable unsigned `subject_id`; nullable `metadata` (`jsonb`); nullable `ip_address` (45); timezone-aware `created_at`. Indexes on `admin_id`, `(subject_type, subject_id)`, and `created_at`. `NULL` admin represents a console/system action. |

## Framework support tables

The skeleton migrations also create:

- `cache` and `cache_locks` for Laravel's database cache store.
- `jobs`, `job_batches`, and `failed_jobs` for Laravel queues. The reference deployment sets `QUEUE_CONNECTION=sync`, so it does not require a queue worker.
- `migrations` when Laravel first applies migrations.

The user migration creates `sessions`, which backs the configured database session driver. These tables are infrastructure, not NEXORA product features.

## Important rules

- One player profile per user; usernames and Discord IDs are unique.
- One game-account record per `(user_id, game)`; self-reported game accounts remain unverified.
- One registration per `(event_id, user_id)`. Re-registration after cancellation reuses the record and places the player at the end of the waitlist when applicable.
- Only `registered` and `checked_in` registrations consume event capacity. Capacity is enforced in application transactions, not a database constraint.
- Waitlist order is `queued_at`, then registration `id`.
- Registration-changing service operations lock the event row. Event admin updates also use that lock when waitlist promotions may be needed.
- Event times are stored/handled as timezone-aware values and API resources return ISO 8601 timestamps.
- Foreign-key deletion behavior is explicit: user deletion cascades to profiles, game accounts, and registrations; creator/decision/audit actor references are set to `NULL` where configured.
- The PostgreSQL migrations enable RLS on `events`, `event_registrations`, and `admin_audit_logs`. They do not automatically enable RLS on every framework or identity table. On Supabase, separately protect all exposed `public` tables as described in [Deployment](../DEPLOYMENT.md).

## Not in the current schema

There are no `teams`, `team_members`, tournament/bracket/match, match-result, leaderboard, achievement, notification, or game catalog tables in the migrations. Game/mode catalog values are application configuration, not database entities.
