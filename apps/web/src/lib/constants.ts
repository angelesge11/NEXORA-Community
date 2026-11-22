// Keep in sync with apps/api/config/nexora.php
export const REGIONS = ["NA", "LATAM", "BR", "EUW", "EUNE", "TR", "MENA", "KR", "JP", "SEA", "OCE", "OTHER"] as const;

export type GameKey = "lol" | "tft" | "val" | "cs2" | "r6";

export const GAME_META: Record<GameKey, { label: string; accent: string; idLabel: string; placeholder: string }> = {
  lol: { label: "League of Legends", accent: "lol", idLabel: "Riot ID", placeholder: "Name#TAG" },
  tft: { label: "Teamfight Tactics", accent: "tft", idLabel: "Riot ID", placeholder: "Name#TAG" },
  val: { label: "VALORANT", accent: "val", idLabel: "Riot ID", placeholder: "Name#TAG" },
  cs2: { label: "Counter-Strike 2", accent: "cs2", idLabel: "Steam profile name", placeholder: "Your Steam name" },
  r6: { label: "Rainbow Six Siege", accent: "r6", idLabel: "Ubisoft username", placeholder: "Your Ubisoft name" },
};

export const GAME_KEYS = Object.keys(GAME_META) as GameKey[];
