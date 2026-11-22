-- Reference DDL mirroring the Milestone 02 migrations (Postgres). Used to verify constraints.
-- The Laravel migrations remain the source of truth.
CREATE TABLE users (
  id bigserial PRIMARY KEY, discord_id varchar(32) NOT NULL UNIQUE, discord_username varchar(64) NOT NULL,
  discord_global_name varchar(64), discord_avatar varchar(64), role varchar(16) NOT NULL DEFAULT 'player',
  last_login_at timestamp, remember_token varchar(100), created_at timestamp, updated_at timestamp,
  CONSTRAINT users_role_check CHECK (role IN ('player','admin')));
CREATE TABLE player_profiles (
  id bigserial PRIMARY KEY, user_id bigint NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  username varchar(24) NOT NULL UNIQUE, display_name varchar(40) NOT NULL, bio varchar(280), region varchar(8),
  avatar_url varchar(255), created_at timestamp, updated_at timestamp,
  CONSTRAINT player_profiles_username_check CHECK (username ~ '^[a-z0-9_]{3,24}$'));
CREATE TABLE game_accounts (
  id bigserial PRIMARY KEY, user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  game varchar(8) NOT NULL, account_name varchar(64) NOT NULL, region varchar(8),
  is_verified boolean NOT NULL DEFAULT false, created_at timestamp, updated_at timestamp,
  UNIQUE (user_id, game), CONSTRAINT game_accounts_game_check CHECK (game IN ('lol','tft','val','cs2','r6')));
CREATE INDEX game_accounts_game_index ON game_accounts(game);
