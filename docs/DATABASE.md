# Database plan (to be refined with migrations in Milestone 02 to 05)

**Identity:** users 1:1 player_profiles; users 1:N game_accounts (per game).
**Catalog:** games 1:N game_modes; maps; game_map_pools (game_mode, map).
**Events:** events (game_mode, status, registration window, capacity) 1:N event_registrations (user or team; status: pending, approved, waitlisted, checked_in, cancelled).
**Teams:** teams 1:N team_members; duos 1:N duo_members (TFT Double Up).
**Tournament spine:** tournaments (event, format, rules_config jsonb) → tournament_stages → tournament_rounds → tournament_matches.
**Team matches:** match_players, match_results (per map/game), map_veto_actions (order, team, action, map).
**TFT path:** game_lobbies → lobby_participants (user or duo) → match_placements (round, placement, points). Scoring table lives in rules_config.
**Progression:** player_statistics, achievements, player_achievements, awards.
**Ops:** notifications, admin_audit_logs (actor, action, subject, before/after jsonb), system_settings.

Rules: foreign keys everywhere; unique (event_id, user_id) on registrations; indexes on event status/start, match status, lobby and round FKs; critical tournament writes in transactions.

## Milestone 02 changes (migrations in `apps/api/database/migrations`)
- **`0001_01_01_000000_create_users_table`** (replaces the Laravel default): `users` (discord_id unique, discord_username, discord_global_name, discord_avatar, role default `player` with CHECK player|admin on Postgres, last_login_at) and `sessions`. No email or password.
- **`2026_11_20_000100_create_player_profiles_table`**: 1:1 with users (unique `user_id`, cascade delete); `username` unique, lowercase `[a-z0-9_]`, 3-24 chars (enforced by the API **and** a PostgreSQL CHECK `player_profiles_username_check`); display_name 40, bio 280, region, avatar_url.
- **`2026_11_20_000200_create_game_accounts_table`**: unique (user_id, game); `game` CHECK in lol|tft|val|cs2|r6 on Postgres; `is_verified` default false; index on `game`.
- Verified on PostgreSQL 16 with `database/schema-m02.sql`: duplicate discord_id, duplicate username, second profile per user, invalid role, invalid game, and duplicate game per user are all rejected, and deleting a user cascades to profile and game accounts. The Laravel migrations themselves have not been run yet.
- CHECK constraints are skipped on non-Postgres drivers so tests can run on SQLite.

## Sessions, cache and rate limits (deployment)
`sessions` (from the users migration) and the framework `cache`/`cache_locks` tables (skeleton migration `0001_01_01_000001_create_cache_table`) back sessions, rate limiting and cache, so no Redis is needed. On Supabase use the **Session pooler** string (port 5432) for both the running app and migrations, and enable row-level security on every `public` table so the platform's REST Data API cannot read them; repeat after each migration that adds tables. All CHECK constraints are PostgreSQL-only (skipped on SQLite so tests can run anywhere); Postgres-specific behaviour was verified with `database/schema-m02.sql` (6 constraint violations incl. username shapes, plus cascade delete), not with the Laravel migrations themselves.