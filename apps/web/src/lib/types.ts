import type { GameKey } from "./constants";

export interface GameAccount { game: GameKey; account_name: string; region: string | null }

export interface PlayerProfile {
  username: string;
  display_name: string;
  bio: string | null;
  region: string | null;
  avatar_url: string | null;
  member_since: string;
  game_accounts: GameAccount[];
}

export interface Me { id: number; role: string; discord_username: string; profile: PlayerProfile }

export interface Paginated<T> { data: T[]; meta: { current_page: number; last_page: number; total: number } }

// ---- Milestone 3: events and registration (mirrors the API resources in apps/api/app/Http/Resources)
export type EventStatus = "draft" | "published" | "cancelled" | "completed";
export type RegistrationState = "open" | "opens_later" | "closed" | "cancelled" | "completed";
export type RegistrationStatus = "pending" | "registered" | "waitlisted" | "checked_in" | "cancelled" | "rejected";

export interface EventItem {
  slug: string;
  title: string;
  description: string | null;
  game: GameKey;
  game_label: string;
  mode: string;
  mode_label: string;
  status: EventStatus;
  starts_at: string;
  registration_opens_at: string;
  registration_closes_at: string;
  check_in_opens_at: string;
  check_in_minutes: number;
  capacity: number;
  requires_approval: boolean;
  registered_count: number;
  waitlist_count: number;
  spots_left: number;
  registration_state: RegistrationState;
}

export interface AdminEvent extends EventItem { id: number; pending_count: number; created_at: string }

export interface Registration {
  status: RegistrationStatus;
  waitlist_position: number | null;
  queued_at: string;
  checked_in_at: string | null;
  event?: { slug: string; title: string; game: GameKey; game_label: string; status: EventStatus; starts_at: string };
}

export interface Participant { username: string; display_name: string; avatar_url: string | null; checked_in: boolean }

export interface AdminRegistration {
  id: number;
  status: RegistrationStatus;
  waitlist_position: number | null;
  queued_at: string;
  checked_in_at: string | null;
  player: { username: string | null; display_name: string | null; avatar_url: string | null; discord_username: string; game_account: string | null };
}

export interface AuditEntry {
  id: number;
  action: string;
  subject_type: string;
  subject_id: number | null;
  metadata: Record<string, unknown> | null;
  admin: { username: string | null; display_name: string | null } | null;
  created_at: string;
}
