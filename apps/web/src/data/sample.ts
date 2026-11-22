// SAMPLE DATA ONLY. Not production data. Replaced by the Laravel API in Milestone 03+.
// Every place this renders shows a visible "Sample data" marker.

export type GameId = "lol-aram" | "lol-sr" | "tft" | "val" | "cs2" | "r6";

export interface Game {
  id: GameId;
  name: string;
  modes: string[];
  format: string;
  accent: string;
}

export const games: Game[] = [
  { id: "lol-aram", name: "League of Legends", modes: ["ARAM Mayhem"], format: "5v5 on Howling Abyss, BO1 or BO3", accent: "lol" },
  { id: "lol-sr", name: "League of Legends", modes: ["Summoner's Rift"], format: "5v5 with roles, brackets up to BO5", accent: "lol" },
  { id: "tft", name: "Teamfight Tactics", modes: ["Solo", "Double Up"], format: "Eight-player lobbies, placement points", accent: "tft" },
  { id: "val", name: "VALORANT", modes: ["5v5"], format: "Map veto, sides, BO1 to BO5", accent: "val" },
  { id: "cs2", name: "Counter-Strike 2", modes: ["5v5"], format: "Map veto, sides, BO1 to BO5", accent: "cs2" },
  { id: "r6", name: "Rainbow Six Siege", modes: ["5v5"], format: "Map veto, sides, BO1 to BO5", accent: "r6" },
];

export interface EventItem {
  id: string;
  title: string;
  game: string;
  accent: string;
  when: string;
  slots: [number, number];
  status: "Open" | "Waitlist" | "Check-in";
}

export const events: EventItem[] = [
  { id: "e1", title: "Friday Night ARAM Mayhem", game: "League of Legends", accent: "lol", when: "Fri 21:00", slots: [18, 20], status: "Open" },
  { id: "e2", title: "TFT Solo Open Lobby Series", game: "Teamfight Tactics", accent: "tft", when: "Sat 19:00", slots: [32, 32], status: "Waitlist" },
  { id: "e3", title: "Summoner's Rift Showdown", game: "League of Legends", accent: "lol", when: "Sun 18:00", slots: [7, 16], status: "Open" },
  { id: "e4", title: "VALORANT Community Cup", game: "VALORANT", accent: "val", when: "Next Sat 17:00", slots: [11, 16], status: "Open" },
  { id: "e5", title: "CS2 Inferno Invitational", game: "Counter-Strike 2", accent: "cs2", when: "Next Sun 20:00", slots: [4, 8], status: "Open" },
];

export interface Result {
  id: string;
  tournament: string;
  game: string;
  accent: string;
  a: string;
  b: string;
  scoreA: number;
  scoreB: number;
  format: string;
}

export const results: Result[] = [
  { id: "r1", tournament: "VALORANT Community Cup", game: "VAL", accent: "val", a: "Night Cartel", b: "Ember Protocol", scoreA: 2, scoreB: 1, format: "BO3: Ascent, Haven, Lotus" },
  { id: "r2", tournament: "CS2 Inferno Invitational", game: "CS2", accent: "cs2", a: "Hollow Point", b: "Vantage Six", scoreA: 13, scoreB: 9, format: "BO1: Inferno" },
  { id: "r3", tournament: "Summoner's Rift Showdown", game: "LoL", accent: "lol", a: "Gilded Wolves", b: "Rift Nomads", scoreA: 1, scoreB: 2, format: "BO3" },
];

export interface Standing { rank: number; name: string; points: number; last: number[] }
export const tftStandings: Standing[] = [
  { rank: 1, name: "Kaelith", points: 41, last: [1, 3, 2, 1] },
  { rank: 2, name: "Moonbrew", points: 38, last: [2, 1, 4, 2] },
  { rank: 3, name: "ZeroDay", points: 35, last: [4, 2, 1, 3] },
  { rank: 4, name: "Ysolde", points: 31, last: [3, 5, 2, 2] },
  { rank: 5, name: "Brisk", points: 27, last: [6, 2, 3, 1] },
];

export const players = [
  { handle: "Kaelith", games: ["TFT"], titles: 3, entered: 14 },
  { handle: "Hexa", games: ["VAL", "CS2"], titles: 2, entered: 19 },
  { handle: "Moonbrew", games: ["TFT", "LoL"], titles: 1, entered: 22 },
  { handle: "Raze_Ops", games: ["R6"], titles: 1, entered: 9 },
];

export const teams = [
  { name: "Night Cartel", game: "VALORANT", members: 6, record: "9W 3L" },
  { name: "Gilded Wolves", game: "League of Legends", members: 7, record: "11W 4L" },
  { name: "Hollow Point", game: "Counter-Strike 2", members: 6, record: "8W 5L" },
];
