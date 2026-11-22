import { screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { api, ApiError } from "../lib/api";
import SignIn from "../pages/SignIn";
import { mockApi, renderApp } from "./helpers";

describe("same-origin API client", () => {
  it("only ever calls relative URLs (no backend host in the browser)", async () => {
    const fetchMock = vi.fn(async (_url: string) => ({ ok: true, status: 200, json: async () => ({}) }) as Response);
    vi.stubGlobal("fetch", fetchMock);
    await api("/api/me");
    expect(fetchMock.mock.calls[0][0]).toBe("/api/me");
  });

  it("fetches the CSRF cookie first when there is none, then sends the token on writes", async () => {
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
    const calls: string[] = [];
    vi.stubGlobal("fetch", vi.fn(async (url: string, init: RequestInit = {}) => {
      calls.push(`${init.method ?? "GET"} ${url}`);
      if (url === "/sanctum/csrf-cookie") document.cookie = "XSRF-TOKEN=tok%3D";
      return { ok: true, status: 200, json: async () => ({}) } as Response;
    }));
    await api("/api/me/profile", { method: "PATCH", body: { bio: "x" } });
    expect(calls).toEqual(["GET /sanctum/csrf-cookie", "PATCH /api/me/profile"]);
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });

  it("surfaces the API's rate-limit message and status", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => ({
      ok: false, status: 429,
      json: async () => ({ message: "Too many requests. Please slow down and try again shortly.", code: "rate_limited", retry_after: 30 }),
    }) as Response));
    const err = (await api("/api/players").catch((e: unknown) => e)) as ApiError;
    expect(err).toBeInstanceOf(ApiError);
    expect(err.status).toBe(429);
    expect(err.message).toMatch(/too many requests/i);
  });

  it("turns a network failure into a friendly error", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => { throw new TypeError("Failed to fetch"); }));
    const err = (await api("/api/players").catch((e: unknown) => e)) as ApiError;
    expect(err.status).toBe(0);
    expect(err.message).toMatch(/can't reach/i);
  });
});

describe("sign-in rate-limit message", () => {
  it("tells the user to wait when OAuth start was throttled", async () => {
    mockApi({ "GET /api/me": { status: 401, json: {} } });
    renderApp([{ path: "/sign-in", element: <SignIn /> }], "/sign-in?error=rate_limited");
    expect(await screen.findByRole("alert")).toHaveTextContent(/too many sign-in attempts/i);
  });
});
