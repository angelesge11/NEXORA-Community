import { vi } from "vitest";
import { render } from "@testing-library/react";
import { createMemoryRouter, RouterProvider, type RouteObject } from "react-router-dom";
import { AuthProvider } from "../features/auth/AuthProvider";
import type { Me, PlayerProfile } from "../lib/types";

export const profile: PlayerProfile = {
  username: "alpha", display_name: "Alpha", bio: "Support main.", region: "SEA", avatar_url: null,
  member_since: "2026-01-15T00:00:00Z", game_accounts: [{ game: "val", account_name: "Alpha#PH1", region: null }],
};
export const me: Me = { id: 1, role: "player", discord_username: "alpha_d", profile };

type Handler = { status?: number; json?: unknown } | ((req: { method: string; body: unknown }) => { status?: number; json?: unknown });

/** Routes are matched on "METHOD /path". Unmatched requests fail the test loudly. */
export function mockApi(routes: Record<string, Handler>) {
  const calls: Array<{ key: string; body: unknown; headers: Record<string, string> }> = [];
  const fn = vi.fn(async (url: string, init: RequestInit = {}) => {
    const path = url;
    const method = init.method ?? "GET";
    const key = `${method} ${path}`;
    const body = init.body ? JSON.parse(init.body as string) : undefined;
    calls.push({ key, body, headers: (init.headers ?? {}) as Record<string, string> });
    const h = routes[key];
    if (!h) throw new Error(`Unmocked request: ${key}`);
    const r = typeof h === "function" ? h({ method, body }) : h;
    const status = r.status ?? 200;
    return { ok: status < 400, status, json: async () => r.json ?? null } as Response;
  });
  vi.stubGlobal("fetch", fn);
  return { calls };
}

export function renderApp(routes: RouteObject[], initial: string) {
  const router = createMemoryRouter(routes, { initialEntries: [initial] });
  render(<AuthProvider><RouterProvider router={router} /></AuthProvider>);
  return router;
}

// ---- Milestone 3 fixtures
import type { AdminEvent, AdminRegistration, EventItem, Registration } from "../lib/types";

const at = (ms: number) => new Date(Date.now() + ms).toISOString();
const HOUR = 3_600_000, DAY = 24 * HOUR;

export const makeEvent = (o: Partial<EventItem> = {}): EventItem => ({
  slug: "friday-cup-ab12", title: "Friday Cup", description: "Bring snacks.",
  game: "val", game_label: "VALORANT", mode: "5v5", mode_label: "5v5", status: "published",
  starts_at: at(7 * DAY), registration_opens_at: at(-DAY), registration_closes_at: at(7 * DAY - HOUR),
  check_in_opens_at: at(7 * DAY - HOUR / 2), check_in_minutes: 30, capacity: 4, requires_approval: false,
  registered_count: 1, waitlist_count: 0, spots_left: 3, registration_state: "open", ...o,
});

export const makeAdminEvent = (o: Partial<AdminEvent> = {}): AdminEvent => ({
  ...makeEvent(), id: 7, pending_count: 0, created_at: at(-2 * DAY), ...o,
});

export const makeReg = (o: Partial<Registration> = {}): Registration => ({
  status: "registered", waitlist_position: null, queued_at: at(-HOUR), checked_in_at: null, ...o,
});

export const makeAdminReg = (id: number, name: string, status: AdminRegistration["status"], extra: Partial<AdminRegistration["player"]> = {}): AdminRegistration => ({
  id, status, waitlist_position: status === "waitlisted" ? 1 : null, queued_at: at(-HOUR), checked_in_at: null,
  player: { username: name.toLowerCase(), display_name: name, avatar_url: null, discord_username: `${name.toLowerCase()}_d`, game_account: `${name}#0001`, ...extra },
});

export const adminMe: Me = { ...me, role: "admin" };
export const paged = <T,>(data: T[], last = 1) => ({ data, meta: { current_page: 1, last_page: last, total: data.length } });
export const signedOut = { "GET /api/me": { status: 401, json: { message: "Unauthenticated." } } };
export const csrf = () => { document.cookie = "XSRF-TOKEN=t"; };
export const clearCsrf = () => { document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT"; };
export const timeAt = at;
