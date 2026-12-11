-- Reference DDL mirroring the Milestone 4A migrations (PostgreSQL). Used to verify the constraints.
-- The Laravel migrations remain the source of truth. Assumes schema-m02.sql and schema-m03.sql exist.
CREATE TABLE tournaments (
  id bigserial PRIMARY KEY, event_id bigint NOT NULL UNIQUE REFERENCES events(id) ON DELETE CASCADE,
  format varchar(24) NOT NULL, status varchar(16) NOT NULL DEFAULT 'setup', rules jsonb NOT NULL, created_at timestamp, updated_at timestamp,
  CONSTRAINT tournaments_format_check CHECK (format IN ('tft_solo','tft_double_up')),
  CONSTRAINT tournaments_status_check CHECK (status IN ('setup','running','completed')));
CREATE TABLE tournament_rounds (
  id bigserial PRIMARY KEY, tournament_id bigint NOT NULL REFERENCES tournaments(id) ON DELETE CASCADE,
  number smallint NOT NULL, status varchar(12) NOT NULL DEFAULT 'draft', published_at timestamptz, created_at timestamp, updated_at timestamp,
  UNIQUE (tournament_id, number),
  CONSTRAINT tournament_rounds_status_check CHECK (status IN ('draft','published')),
  CONSTRAINT tournament_rounds_number_check CHECK (number BETWEEN 1 AND 12),
  CONSTRAINT tournament_rounds_published_check CHECK ((status = 'published') = (published_at IS NOT NULL)));
CREATE TABLE duos (id bigserial PRIMARY KEY, tournament_id bigint NOT NULL REFERENCES tournaments(id) ON DELETE CASCADE, name varchar(60), created_at timestamp, updated_at timestamp, UNIQUE (id, tournament_id));
CREATE TABLE duo_members (
  id bigserial PRIMARY KEY, duo_id bigint NOT NULL,
  tournament_id bigint NOT NULL REFERENCES tournaments(id) ON DELETE CASCADE, user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  created_at timestamp, updated_at timestamp, UNIQUE (duo_id, user_id), UNIQUE (tournament_id, user_id),
  FOREIGN KEY (duo_id, tournament_id) REFERENCES duos(id, tournament_id) ON DELETE CASCADE);
CREATE TABLE game_lobbies (id bigserial PRIMARY KEY, round_id bigint NOT NULL REFERENCES tournament_rounds(id) ON DELETE CASCADE, number smallint NOT NULL, created_at timestamp, updated_at timestamp, UNIQUE (round_id, number), UNIQUE (id, round_id));
CREATE TABLE lobby_participants (
  id bigserial PRIMARY KEY, lobby_id bigint NOT NULL,
  round_id bigint NOT NULL REFERENCES tournament_rounds(id) ON DELETE CASCADE,
  user_id bigint REFERENCES users(id) ON DELETE CASCADE, duo_id bigint REFERENCES duos(id) ON DELETE CASCADE,
  outcome varchar(12) NOT NULL DEFAULT 'pending', placement smallint, points smallint NOT NULL DEFAULT 0, created_at timestamp, updated_at timestamp,
  UNIQUE (round_id, user_id), UNIQUE (round_id, duo_id),
  FOREIGN KEY (lobby_id, round_id) REFERENCES game_lobbies(id, round_id) ON DELETE CASCADE,
  CONSTRAINT lobby_participants_entrant_check CHECK ((user_id IS NOT NULL) <> (duo_id IS NOT NULL)),
  CONSTRAINT lobby_participants_outcome_check CHECK (outcome IN ('pending','placed','no_show','disqualified')),
  CONSTRAINT lobby_participants_placement_check CHECK ((outcome = 'placed') = (placement IS NOT NULL) AND (placement IS NULL OR placement BETWEEN 1 AND 8)),
  CONSTRAINT lobby_participants_points_check CHECK (points BETWEEN 0 AND 100 AND (outcome = 'placed' OR points = 0)));
CREATE INDEX lobby_participants_lobby_index ON lobby_participants(lobby_id);
CREATE UNIQUE INDEX lobby_participants_lobby_placement_unique ON lobby_participants (lobby_id, placement) WHERE placement IS NOT NULL;
ALTER TABLE tournaments ENABLE ROW LEVEL SECURITY; ALTER TABLE tournament_rounds ENABLE ROW LEVEL SECURITY; ALTER TABLE duos ENABLE ROW LEVEL SECURITY;
ALTER TABLE duo_members ENABLE ROW LEVEL SECURITY; ALTER TABLE game_lobbies ENABLE ROW LEVEL SECURITY; ALTER TABLE lobby_participants ENABLE ROW LEVEL SECURITY;
