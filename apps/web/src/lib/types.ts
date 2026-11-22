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
