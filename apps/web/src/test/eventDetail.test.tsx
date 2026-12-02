import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import EventDetail from "../pages/EventDetail";
import type { EventItem, Registration } from "../lib/types";
import { clearCsrf, csrf, makeEvent, makeReg, me, mockApi, paged, renderApp, signedOut, timeAt } from "./helpers";

beforeEach(csrf);
afterEach(clearCsrf);

const SLUG = "friday-cup-ab12";
const routes = [{ path: "/events/:slug", element: <EventDetail /> }];
const people = [
  { username: "alpha", display_name: "Alpha", avatar_url: null, checked_in: false },
  { username: "bravo", display_name: "Bravo", avatar_url: null, checked_in: true },
];

type Extra = Record<string, Parameters<typeof mockApi>[0][string]>;

/** Mock the three event endpoints plus the session; `reg` = the player's own registration (signed in only). */
function setup(o: { event?: EventItem; reg?: Registration | null; signedIn?: boolean; extra?: Extra } = {}) {
  const signedIn = o.signedIn ?? true;
  return mockApi({
    ...(signedIn ? { "GET /api/me": { json: me } } : signedOut),
    [`GET /api/events/${SLUG}`]: { json: { data: o.event ?? makeEvent() } },
    [`GET /api/events/${SLUG}/participants`]: { json: paged(people) },
    ...(signedIn ? { [`GET /api/events/${SLUG}/registration`]: { json: { data: o.reg ?? null } } } : {}),
    ...o.extra,
  });
}

describe("event page: what everyone sees", () => {
  it("shows the details, the counts, the time zone note and who is registered", async () => {
    setup({ signedIn: false });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByRole("heading", { level: 1, name: "Friday Cup" })).toBeInTheDocument();
    expect(screen.getByText("Bring snacks.")).toBeInTheDocument();
    expect(screen.getByText(/1\/4 registered/)).toBeInTheDocument();
    expect(screen.getByText(/Times are shown in your time zone/)).toBeInTheDocument();
    expect(await screen.findByRole("link", { name: /Alpha/ })).toHaveAttribute("href", "/players/alpha");
    expect(screen.getByText("Checked in")).toBeInTheDocument();
  });

  it("asks visitors to sign in rather than showing a register button", async () => {
    setup({ signedIn: false });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("Sign in with Discord to register for this event.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Sign in" })).toHaveAttribute("href", "/sign-in");
    expect(screen.queryByRole("button", { name: "Register" })).not.toBeInTheDocument();
  });

  it("handles an unknown event, a server error, and cancelled / finished events", async () => {
    mockApi({ ...signedOut, [`GET /api/events/${SLUG}`]: { status: 404, json: { message: "Not found." } }, [`GET /api/events/${SLUG}/participants`]: { status: 404, json: {} } });
    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByText("Event not found")).toBeInTheDocument();
  });

  it("shows an error with retry when the API fails", async () => {
    mockApi({ ...signedOut, [`GET /api/events/${SLUG}`]: { status: 500, json: { message: "Server Error" } }, [`GET /api/events/${SLUG}/participants`]: { status: 500, json: {} } });
    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByRole("alert")).toHaveTextContent("Couldn't load this event");
    expect(screen.getByRole("button", { name: "Try again" })).toBeInTheDocument();
  });

  it.each([
    ["cancelled", "This event was cancelled."],
    ["completed", "This event has finished."],
  ] as const)("%s events offer no registration", async (state, text) => {
    setup({ event: makeEvent({ registration_state: state, status: state }) });
    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByText(text)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Register|Join|Request/ })).not.toBeInTheDocument();
  });

  it("explains a window that hasn't opened or has closed", async () => {
    setup({ event: makeEvent({ registration_state: "opens_later" }) });
    const first = renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByText(/Registration opens/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Register" })).not.toBeInTheDocument();
    void first;
  });
});

describe("event page: registering", () => {
  it("registers a player and updates the page", async () => {
    const api = setup({
      extra: { [`POST /api/events/${SLUG}/registration`]: { status: 201, json: { data: makeReg({ status: "registered" }) } } },
    });
    renderApp(routes, "/events/friday-cup-ab12");

    await userEvent.click(await screen.findByRole("button", { name: "Register" }));

    expect(await screen.findByText("You're registered")).toBeInTheDocument();
    expect(api.calls.filter((c) => c.key === `POST /api/events/${SLUG}/registration`)).toHaveLength(1);
    expect(screen.getByRole("button", { name: "Cancel registration" })).toBeInTheDocument();
  });

  it("labels the button for a full event and for an approval event", async () => {
    setup({ event: makeEvent({ spots_left: 0, registered_count: 4 }) });
    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByRole("button", { name: "Join waitlist" })).toBeInTheDocument();
  });

  it("labels the button for an approval event", async () => {
    setup({ event: makeEvent({ requires_approval: true }) });
    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByRole("button", { name: "Request to join" })).toBeInTheDocument();
    expect(screen.getByText("Organizers approve entries for this event.")).toBeInTheDocument();
  });

  it("shows the server's reason and a link to fix it when a game account is missing", async () => {
    setup({
      extra: { [`POST /api/events/${SLUG}/registration`]: { status: 422, json: { message: "Link your VALORANT account on your profile before registering." } } },
    });
    renderApp(routes, "/events/friday-cup-ab12");

    await userEvent.click(await screen.findByRole("button", { name: "Register" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("Link your VALORANT account on your profile before registering.");
    expect(screen.getByRole("link", { name: "Open your profile" })).toHaveAttribute("href", "/account");
    expect(screen.getByRole("button", { name: "Register" })).toBeEnabled(); // the player can try again
  });

  it("shows any other refusal from the API", async () => {
    setup({ extra: { [`POST /api/events/${SLUG}/registration`]: { status: 409, json: { message: "You are already registered for this event." } } } });
    renderApp(routes, "/events/friday-cup-ab12");

    await userEvent.click(await screen.findByRole("button", { name: "Register" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("You are already registered for this event.");
  });
});

describe("event page: an existing registration", () => {
  it("pending: says the request is waiting and lets the player withdraw", async () => {
    setup({ reg: makeReg({ status: "pending" }), event: makeEvent({ requires_approval: true }) });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("Request sent")).toBeInTheDocument();
    expect(screen.getByText("An organizer will review your request.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Cancel registration" })).toBeInTheDocument();
  });

  it("waitlisted: shows the position, and cancelling returns the player to the register button", async () => {
    const api = setup({
      reg: makeReg({ status: "waitlisted", waitlist_position: 2 }),
      extra: { [`DELETE /api/events/${SLUG}/registration`]: { json: { data: makeReg({ status: "cancelled" }) } } },
    });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("You're on the waitlist (#2)")).toBeInTheDocument();
    await userEvent.click(screen.getByRole("button", { name: "Cancel registration" }));

    expect(await screen.findByRole("button", { name: "Register" })).toBeInTheDocument();
    expect(api.calls.some((c) => c.key === `DELETE /api/events/${SLUG}/registration`)).toBe(true);
  });

  it("registered: check-in is disabled until the check-in window opens", async () => {
    setup({ reg: makeReg({ status: "registered" }) }); // fixture: check-in opens in about a week
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("You're registered")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Check in" })).toBeDisabled();
    expect(screen.getByText("Check-in isn't open yet.")).toBeInTheDocument();
  });

  it("registered: checks in once the window is open", async () => {
    const api = setup({
      event: makeEvent({ check_in_opens_at: timeAt(-60_000), starts_at: timeAt(29 * 60_000) }),
      reg: makeReg({ status: "registered" }),
      extra: { [`POST /api/events/${SLUG}/registration/check-in`]: { json: { data: makeReg({ status: "checked_in", checked_in_at: timeAt(0) }) } } },
    });
    renderApp(routes, "/events/friday-cup-ab12");

    const button = await screen.findByRole("button", { name: "Check in" });
    expect(button).toBeEnabled();
    await userEvent.click(button);

    expect(await screen.findByText("You're checked in")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Check in" })).not.toBeInTheDocument();
    expect(api.calls.some((c) => c.key === `POST /api/events/${SLUG}/registration/check-in`)).toBe(true);
  });

  it("after registration closes: no cancel button, and a pointer to the organizers", async () => {
    setup({ event: makeEvent({ registration_state: "closed" }), reg: makeReg({ status: "registered" }) });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("You're registered")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Cancel registration" })).not.toBeInTheDocument();
    expect(screen.getByText(/Contact an organizer if you need to be removed/)).toBeInTheDocument();
  });

  it("closed and not registered: says registration closed", async () => {
    setup({ event: makeEvent({ registration_state: "closed" }) });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText(/Registration closed/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Register" })).not.toBeInTheDocument();
  });

  it("declined: says so and offers no way to re-register", async () => {
    setup({ reg: makeReg({ status: "rejected" }) });
    renderApp(routes, "/events/friday-cup-ab12");

    expect(await screen.findByText("Your registration for this event was declined.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Register|Join|Request/ })).not.toBeInTheDocument();
  });

  it("never flashes a Register button at someone who is already registered while it loads", async () => {
    setup({ reg: makeReg({ status: "registered" }) });
    const seen: string[] = [];
    const watch = new MutationObserver(() => {
      if (screen.queryByRole("button", { name: /^(Register|Join waitlist|Request to join)$/ })) seen.push("join button");
    });
    watch.observe(document.body, { childList: true, subtree: true });

    renderApp(routes, "/events/friday-cup-ab12");
    expect(await screen.findByText("You're registered")).toBeInTheDocument();
    watch.disconnect();

    expect(seen).toEqual([]);
  });
});
