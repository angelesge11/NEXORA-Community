-- Reference DDL mirroring the Milestone 3 migrations (PostgreSQL). Used to verify the constraints.
-- The Laravel migrations remain the source of truth. Assumes schema-m02.sql (users) exists.
CREATE TABLE events (
  id bigserial PRIMARY KEY, slug varchar(80) NOT NULL UNIQUE, title varchar(120) NOT NULL, description text,
  game varchar(8) NOT NULL, mode varchar(16) NOT NULL, status varchar(16) NOT NULL DEFAULT 'draft',
  starts_at timestamptz NOT NULL, registration_opens_at timestamptz NOT NULL, registration_closes_at timestamptz NOT NULL,
  check_in_minutes smallint NOT NULL DEFAULT 30, capacity smallint NOT NULL, requires_approval boolean NOT NULL DEFAULT false,
  created_by bigint REFERENCES users(id) ON DELETE SET NULL, created_at timestamp, updated_at timestamp,
  CONSTRAINT events_game_check CHECK (game IN ('lol','tft','val','cs2','r6')),
  CONSTRAINT events_status_check CHECK (status IN ('draft','published','cancelled','completed')),
  CONSTRAINT events_mode_check CHECK ((game = 'lol' AND mode IN ('aram','summoners_rift')) OR (game = 'tft' AND mode IN ('solo','double_up')) OR (game IN ('val','cs2','r6') AND mode = '5v5')),
  CONSTRAINT events_capacity_check CHECK (capacity BETWEEN 1 AND 1000),
  CONSTRAINT events_check_in_check CHECK (check_in_minutes BETWEEN 0 AND 1440),
  CONSTRAINT events_window_check CHECK (registration_opens_at < registration_closes_at AND registration_closes_at <= starts_at));
CREATE INDEX events_status_starts_at_index ON events(status, starts_at);
CREATE INDEX events_game_index ON events(game);
CREATE TABLE event_registrations (
  id bigserial PRIMARY KEY, event_id bigint NOT NULL REFERENCES events(id) ON DELETE CASCADE,
  user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE, status varchar(16) NOT NULL,
  queued_at timestamptz NOT NULL, checked_in_at timestamptz, decided_by bigint REFERENCES users(id) ON DELETE SET NULL,
  created_at timestamp, updated_at timestamp, UNIQUE (event_id, user_id),
  CONSTRAINT event_registrations_status_check CHECK (status IN ('pending','registered','waitlisted','checked_in','cancelled','rejected')));
CREATE INDEX event_registrations_lookup ON event_registrations(event_id, status, queued_at);
CREATE TABLE admin_audit_logs (
  id bigserial PRIMARY KEY, admin_id bigint REFERENCES users(id) ON DELETE SET NULL, action varchar(64) NOT NULL,
  subject_type varchar(32) NOT NULL, subject_id bigint, metadata jsonb, ip_address varchar(45), created_at timestamptz NOT NULL);
ALTER TABLE events ENABLE ROW LEVEL SECURITY;
ALTER TABLE event_registrations ENABLE ROW LEVEL SECURITY;
ALTER TABLE admin_audit_logs ENABLE ROW LEVEL SECURITY;
