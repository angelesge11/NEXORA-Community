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
