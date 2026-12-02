import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import Account from "../pages/Account";
import Events from "../pages/Events";
import Home from "../pages/Home";
import RequireAuth from "../features/auth/RequireAuth";
import { adminMe, clearCsrf, csrf, makeEvent, makeReg, me, mockApi, paged, renderApp, signedOut } from "./helpers";

beforeEach(csrf);
afterEach(clearCsrf);

const events = [
  makeEvent({ slug: "friday-cup-ab12", title: "Friday Cup" }),
  makeEvent({ slug: "full-one-cd34", title: "Full House", registered_count: 4, spots_left: 0 }),
  makeEvent({ slug: "later-ef56", title: "Later Event", registration_state: "opens_later" }),
];

describe("events page", () => {
  const routes = [{ path: "/events", element: <Events /> }];

  it("lists upcoming events with their registration status, each linking to its page", async () => {
    mockApi({ ...signedOut, "GET /api/events?when=upcoming&page=1": { json: paged(events) } });
    renderApp(routes, "/events");

    expect(await screen.findByText("Friday Cup")).toBeInTheDocument();
    expect(screen.getByText("Open")).toBeInTheDocument();
    expect(screen.getByText("Full, waitlist open")).toBeInTheDocument();
    expect(screen.getByText("Opens soon")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Friday Cup/ })).toHaveAttribute("href", "/events/friday-cup-ab12");
  });

  it("asks the API for the chosen tab and game", async () => {
    const api = mockApi({
      ...signedOut,
      "GET /api/events?when=upcoming&page=1": { json: paged(events) },
      "GET /api/events?when=past&page=1": { json: paged([]) },
      "GET /api/events?when=past&game=cs2&page=1": { json: paged([makeEvent({ title: "Old CS2 Night", status: "completed", registration_state: "completed" })]) },
    });
    renderApp(routes, "/events");
    await screen.findByText("Friday Cup");

    await userEvent.click(screen.getByRole("button", { name: "Past" }));
    expect(await screen.findByText("No finished events yet.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Past" })).toHaveAttribute("aria-pressed", "true");

    await userEvent.selectOptions(screen.getByLabelText("Game"), "cs2");
    expect(await screen.findByText("Old CS2 Night")).toBeInTheDocument();
    expect(screen.getByText("Finished")).toBeInTheDocument();
    expect(api.calls.map((c) => c.key)).toContain("GET /api/events?when=past&game=cs2&page=1");
  });

  it("shows an empty state", async () => {
    mockApi({ ...signedOut, "GET /api/events?when=upcoming&page=1": { json: paged([]) } });
    renderApp(routes, "/events");
    expect(await screen.findByText("No upcoming events yet. Check back soon.")).toBeInTheDocument();
  });

  it("shows an error with a working retry", async () => {
    let calls = 0;
    mockApi({
      ...signedOut,
      "GET /api/events?when=upcoming&page=1": () => (++calls === 1 ? { status: 500, json: { message: "Server Error" } } : { json: paged(events) }),
    });
    renderApp(routes, "/events");

    expect(await screen.findByRole("alert")).toHaveTextContent("Couldn't load events");
    await userEvent.click(screen.getByRole("button", { name: "Try again" }));
    expect(await screen.findByText("Friday Cup")).toBeInTheDocument();
  });

  it("pages through results", async () => {
    const api = mockApi({
      ...signedOut,
      "GET /api/events?when=upcoming&page=1": { json: { data: [events[0]], meta: { current_page: 1, last_page: 2, total: 13 } } },
      "GET /api/events?when=upcoming&page=2": { json: { data: [events[1]], meta: { current_page: 2, last_page: 2, total: 13 } } },
    });
    renderApp(routes, "/events");
    await screen.findByText("Friday Cup");

    await userEvent.click(screen.getByRole("button", { name: "Next" }));
    expect(await screen.findByText("Full House")).toBeInTheDocument();
    expect(api.calls.map((c) => c.key)).toContain("GET /api/events?when=upcoming&page=2");
  });
});

describe("homepage events", () => {
  const routes = [{ path: "/", element: <Home /> }];

  it("shows the real next event and upcoming list, not sample data", async () => {
    mockApi({ ...signedOut, "GET /api/events?when=upcoming&page=1": { json: paged(events) } });
    renderApp(routes, "/");

    expect(await screen.findByRole("link", { name: "Friday Cup" })).toHaveAttribute("href", "/events/friday-cup-ab12");
    expect(screen.getByText("Full House")).toBeInTheDocument();
    expect(screen.queryByText("Friday Night ARAM Mayhem")).not.toBeInTheDocument(); // old sample event
  });

  it("explains an empty calendar instead of inventing events", async () => {
    mockApi({ ...signedOut, "GET /api/events?when=upcoming&page=1": { json: paged([]) } });
    renderApp(routes, "/");

    expect(await screen.findByText("No event is scheduled yet.")).toBeInTheDocument();
    expect(screen.getByText("No events are scheduled yet. Check back soon.")).toBeInTheDocument();
  });

  it("degrades quietly when the events API fails", async () => {
    mockApi({ ...signedOut, "GET /api/events?when=upcoming&page=1": { status: 500, json: {} } });
    renderApp(routes, "/");

    expect(await screen.findByText("Events couldn't be loaded right now.")).toBeInTheDocument();
    expect(screen.getByText("Play")).toBeInTheDocument(); // the rest of the page still renders
  });
});

describe("account: your events", () => {
  const routes = [{ path: "/account", element: <RequireAuth><Account /></RequireAuth> }];

  it("lists active registrations with status and waitlist position", async () => {
    mockApi({
      "GET /api/me": { json: me },
      "GET /api/me/registrations": {
        json: { data: [
          makeReg({ status: "waitlisted", waitlist_position: 2, event: { slug: "a-1", title: "Waitlisted Cup", game: "val", game_label: "VALORANT", status: "published", starts_at: new Date().toISOString() } }),
          makeReg({ status: "checked_in", event: { slug: "b-2", title: "Checked Cup", game: "cs2", game_label: "Counter-Strike 2", status: "published", starts_at: new Date().toISOString() } }),
        ] },
      },
    });
    renderApp(routes, "/account");

    const row = await screen.findByRole("link", { name: /Waitlisted Cup/ });
    expect(row).toHaveAttribute("href", "/events/a-1");
    expect(within(row).getByText(/Waitlisted #2/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Checked Cup/ })).toBeInTheDocument();
  });

  it("invites you to browse when there is nothing yet", async () => {
    mockApi({ "GET /api/me": { json: me }, "GET /api/me/registrations": { json: { data: [] } } });
    renderApp(routes, "/account");

    expect(await screen.findByText(/You haven't registered for anything yet/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Browse events" })).toHaveAttribute("href", "/events");
  });

  it("shows the organizer link only to administrators", async () => {
    mockApi({ "GET /api/me": { json: adminMe }, "GET /api/me/registrations": { json: { data: [] } } });
    renderApp(routes, "/account");
    expect(await screen.findByRole("link", { name: "Organizer tools" })).toHaveAttribute("href", "/admin");
  });

  it("hides the organizer link from players", async () => {
    mockApi({ "GET /api/me": { json: me }, "GET /api/me/registrations": { json: { data: [] } } });
    renderApp(routes, "/account");
    await screen.findByText("Your events");
    await waitFor(() => expect(screen.queryByRole("link", { name: "Organizer tools" })).not.toBeInTheDocument());
  });
});
