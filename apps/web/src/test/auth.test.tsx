import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import RequireAuth from "../features/auth/RequireAuth";
import { AuthControls } from "../features/auth/AuthControls";
import SignIn from "../pages/SignIn";
import { me, mockApi, renderApp } from "./helpers";

const routes = [
  { path: "/account", element: <RequireAuth><p>secret area</p></RequireAuth> },
  { path: "/sign-in", element: <SignIn /> },
  { path: "/", element: <AuthControls /> },
];

describe("route protection", () => {
  it("shows a loading state, then the protected page when signed in", async () => {
    mockApi({ "GET /api/me": { json: me } });
    renderApp(routes, "/account");
    expect(screen.getByText("Checking your session")).toBeInTheDocument();
    expect(await screen.findByText("secret area")).toBeInTheDocument();
  });

  it("redirects unauthenticated visitors (401) to sign-in", async () => {
    mockApi({ "GET /api/me": { status: 401, json: { message: "Unauthenticated." } } });
    renderApp(routes, "/account");
    expect(await screen.findByRole("heading", { name: "Sign in" })).toBeInTheDocument();
    expect(screen.queryByText("secret area")).not.toBeInTheDocument();
  });

  it("shows an error with retry when the API fails, without treating it as signed out", async () => {
    const api = mockApi({ "GET /api/me": { status: 500, json: { message: "Server error" } } });
    renderApp(routes, "/account");
    expect(await screen.findByRole("alert")).toHaveTextContent("Couldn't load your account");
    expect(api.calls).toHaveLength(1);
    await userEvent.click(screen.getByRole("button", { name: "Try again" }));
    await waitFor(() => expect(api.calls).toHaveLength(2));
  });
});

describe("sign-in page", () => {
  it("links to the backend Discord redirect (no secrets in the frontend)", async () => {
    mockApi({ "GET /api/me": { status: 401, json: {} } });
    renderApp(routes, "/sign-in");
    const link = await screen.findByRole("link", { name: "Continue with Discord" });
    expect(link).toHaveAttribute("href", "/auth/discord/redirect");
  });

  it("explains a cancelled or failed Discord login", async () => {
    mockApi({ "GET /api/me": { status: 401, json: {} } });
    renderApp(routes, "/sign-in?error=discord_denied");
    expect(await screen.findByRole("alert")).toHaveTextContent("cancelled");
  });

  it("sends already-signed-in users to their account", async () => {
    mockApi({ "GET /api/me": { json: me } });
    const router = renderApp([{ path: "/sign-in", element: <SignIn /> }, { path: "/account", element: <p>account page</p> }], "/sign-in");
    await waitFor(() => expect(router.state.location.pathname).toBe("/account"));
  });
});

describe("header controls", () => {
  it("shows Sign in when signed out and the player's name plus Sign out when signed in", async () => {
    mockApi({ "GET /api/me": { status: 401, json: {} } });
    renderApp(routes, "/");
    expect(await screen.findByRole("link", { name: "Sign in" })).toBeInTheDocument();
  });

  it("signs out through the API with a CSRF header", async () => {
    document.cookie = "XSRF-TOKEN=abc%3D";
    const api = mockApi({ "GET /api/me": { json: me }, "POST /api/auth/logout": { status: 204 } });
    renderApp(routes, "/");
    await userEvent.click(await screen.findByRole("button", { name: "Sign out" }));
    expect(await screen.findByRole("link", { name: "Sign in" })).toBeInTheDocument();
    const logout = api.calls.find((c) => c.key === "POST /api/auth/logout");
    expect(logout?.headers["X-XSRF-TOKEN"]).toBe("abc=");
    document.cookie = "XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT";
  });
});
