import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import Account from "../pages/Account";
import PlayerProfilePage from "../pages/PlayerProfilePage";
import Players from "../pages/Players";
import RequireAuth from "../features/auth/RequireAuth";
import { me, mockApi, profile, renderApp } from "./helpers";

const accountRoute = [{ path: "/account", element: <RequireAuth><Account /></RequireAuth> }];
const playerRoute = [{ path: "/players/:username", element: <PlayerProfilePage /> }];

describe("account profile editing", () => {
  it("shows server validation errors next to the field", async () => {
    document.cookie = "XSRF-TOKEN=t";
    mockApi({
      "GET /api/me": { json: me },
      "PATCH /api/me/profile": { status: 422, json: { message: "invalid", errors: { username: ["The username has already been taken."] } } },
    });
    renderApp(accountRoute, "/account");
    const input = await screen.findByLabelText("Username");
    await userEvent.clear(input);
    await userEvent.type(input, "taken");
    await userEvent.click(screen.getByRole("button", { name: "Save profile" }));
    expect(await screen.findByText("The username has already been taken.")).toBeInTheDocument();
    expect(input).toHaveAttribute("aria-invalid", "true");
  });

  it("saves changes and confirms", async () => {
    const api = mockApi({
      "GET /api/me": { json: me },
      "PATCH /api/me/profile": ({ body }) => ({ json: { ...me, profile: { ...profile, ...(body as object) } } }),
    });
    renderApp(accountRoute, "/account");
    const name = await screen.findByLabelText("Display name");
    await userEvent.clear(name);
    await userEvent.type(name, "Alpha Prime");
    await userEvent.click(screen.getByRole("button", { name: "Save profile" }));
    expect(await screen.findByText("Profile saved.")).toBeInTheDocument();
    expect(api.calls.find((c) => c.key === "PATCH /api/me/profile")?.body).toMatchObject({ display_name: "Alpha Prime", region: "SEA" });
  });

  it("links a game account and surfaces Riot ID errors", async () => {
    mockApi({
      "GET /api/me": { json: me },
      "PUT /api/me/game-accounts/lol": { status: 422, json: { message: "invalid", errors: { account_name: ["Enter your Riot ID like Name#TAG."] } } },
    });
    renderApp(accountRoute, "/account");
    await userEvent.type(await screen.findByLabelText("League of Legends Riot ID"), "NoTag");
    await userEvent.click(screen.getAllByRole("button", { name: "Link" })[0]);
    expect(await screen.findByText("Enter your Riot ID like Name#TAG.")).toBeInTheDocument();
  });
});

describe("public player profile", () => {
  it("renders the profile without needing authentication", async () => {
    mockApi({ "GET /api/players/alpha": { json: { data: profile } } });
    renderApp(playerRoute, "/players/alpha");
    expect(screen.getByText("Loading player")).toBeInTheDocument();
    expect(await screen.findByRole("heading", { name: "Alpha" })).toBeInTheDocument();
    expect(screen.getByText("Alpha#PH1")).toBeInTheDocument();
    expect(screen.getByText("Support main.")).toBeInTheDocument();
  });

  it("shows not-found for unknown players", async () => {
    mockApi({ "GET /api/players/ghost": { status: 404, json: { message: "Not found" } } });
    renderApp(playerRoute, "/players/ghost");
    expect(await screen.findByText("Player not found")).toBeInTheDocument();
  });

  it("shows an error state with retry on server failure", async () => {
    mockApi({ "GET /api/players/alpha": { status: 500, json: { message: "Boom" } } });
    renderApp(playerRoute, "/players/alpha");
    expect(await screen.findByRole("alert")).toHaveTextContent("Couldn't load this player");
    expect(screen.getByRole("button", { name: "Try again" })).toBeInTheDocument();
  });
});

describe("player directory", () => {
  it("lists players and handles the empty state", async () => {
    mockApi({
      "GET /api/me": { status: 401, json: {} },
      "GET /api/players?page=1": { json: { data: [profile], meta: { current_page: 1, last_page: 1, total: 1 } } },
      "GET /api/players?page=1&search=zzz": { json: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } },
    });
    renderApp([{ path: "/players", element: <Players /> }], "/players");
    expect(await screen.findByText("Alpha")).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText("Search players"), "zzz");
    await userEvent.click(screen.getByRole("button", { name: "Search" }));
    await waitFor(() => expect(screen.getByText(/No players match/)).toBeInTheDocument());
  });
});
