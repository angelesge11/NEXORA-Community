import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import RequireAdmin from "../features/auth/RequireAdmin";
import AdminLayout from "../layouts/AdminLayout";
import AdminAudit from "../pages/admin/AdminAudit";
import AdminEventNew from "../pages/admin/AdminEventNew";
import AdminEventPage from "../pages/admin/AdminEventPage";
import AdminEvents from "../pages/admin/AdminEvents";
import SignIn from "../pages/SignIn";
import { adminMe, clearCsrf, csrf, makeAdminEvent, makeAdminReg, me, mockApi, paged, renderApp, signedOut, timeAt } from "./helpers";

beforeEach(csrf);
afterEach(() => { clearCsrf(); vi.unstubAllGlobals(); document.querySelectorAll("script[data-sakuga]").forEach((s) => s.remove()); });

describe("organizer access", () => {
  const routes = [
    { path: "/admin", element: <RequireAdmin><p>organizer area</p></RequireAdmin> },
    { path: "/sign-in", element: <SignIn /> },
  ];

  it("lets administrators in", async () => {
    mockApi({ "GET /api/me": { json: adminMe } });
    renderApp(routes, "/admin");
    expect(await screen.findByText("organizer area")).toBeInTheDocument();
  });

  it("turns players away with a clear message", async () => {
    mockApi({ "GET /api/me": { json: me } });
    renderApp(routes, "/admin");
    expect(await screen.findByText("Organizers only")).toBeInTheDocument();
    expect(screen.queryByText("organizer area")).not.toBeInTheDocument();
  });

  it("sends visitors to sign in", async () => {
    mockApi(signedOut);
    renderApp(routes, "/admin");
    expect(await screen.findByRole("heading", { name: "Sign in" })).toBeInTheDocument();
  });

  it("never loads the animation scripts in the organizer layout", async () => {
    mockApi({ "GET /api/me": { json: adminMe }, "GET /api/admin/events?page=1": { json: paged([]) } });
    renderApp([{ path: "/admin", element: <RequireAdmin><AdminLayout /></RequireAdmin>, children: [{ index: true, element: <AdminEvents /> }] }], "/admin");

    expect(await screen.findByText("No events yet. Create the first one.")).toBeInTheDocument();
    expect(document.querySelectorAll("script[data-sakuga]")).toHaveLength(0);
    expect(screen.getByRole("navigation", { name: "Organizer" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Audit log" })).toHaveAttribute("href", "/admin/audit");
  });
});

describe("organizer event list", () => {
  const routes = [{ path: "/admin", element: <AdminEvents /> }];

  it("shows every event with what needs attention", async () => {
    mockApi({
      "GET /api/me": { json: adminMe },
      "GET /api/admin/events?page=1": {
        json: paged([
          makeAdminEvent({ id: 7, title: "Friday Cup", status: "published", pending_count: 3, waitlist_count: 2, registered_count: 4, capacity: 8 }),
          makeAdminEvent({ id: 8, title: "Secret Draft", status: "draft" }),
        ]),
      },
    });
    renderApp(routes, "/admin");

    const link = await screen.findByRole("link", { name: "Friday Cup" });
    expect(link).toHaveAttribute("href", "/admin/events/7");
    expect(screen.getByText("3 pending")).toBeInTheDocument();
    expect(screen.getByText("2 waitlisted")).toBeInTheDocument();
    expect(screen.getByText("4/8")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Secret Draft" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "New event" })).toHaveAttribute("href", "/admin/events/new");
  });

  it("handles an API failure", async () => {
    mockApi({ "GET /api/me": { json: adminMe }, "GET /api/admin/events?page=1": { status: 500, json: {} } });
    renderApp(routes, "/admin");
    expect(await screen.findByRole("alert")).toHaveTextContent("Couldn't load events");
  });
});

describe("creating an event", () => {
  const routes = [
    { path: "/admin/events/new", element: <AdminEventNew /> },
    { path: "/admin/events/:id", element: <p>created event page</p> },
  ];

  it("sends UTC times, real numbers and booleans, then opens the new event", async () => {
    const api = mockApi({
      "GET /api/me": { json: adminMe },
      "POST /api/admin/events": { status: 201, json: { data: makeAdminEvent({ id: 42 }) } },
    });
    renderApp(routes, "/admin/events/new");

    await userEvent.type(await screen.findByLabelText("Title"), "  Sunday Showdown  ");
    await userEvent.click(screen.getByLabelText("Organizers approve each entry"));
    await userEvent.click(screen.getByRole("button", { name: "Create draft" }));

    expect(await screen.findByText("created event page")).toBeInTheDocument();
    const body = api.calls.find((c) => c.key === "POST /api/admin/events")!.body as Record<string, unknown>;
    expect(body.title).toBe("Sunday Showdown");
    expect(body.description).toBeNull();
    expect(body.game).toBe("val");
    expect(body.mode).toBe("5v5");
    expect(body.capacity).toBe(16);
    expect(body.check_in_minutes).toBe(30);
    expect(body.requires_approval).toBe(true);
    for (const k of ["starts_at", "registration_opens_at", "registration_closes_at"]) expect(body[k]).toMatch(/^\d{4}-\d\d-\d\dT.*Z$/);
    expect(new Date(body.registration_closes_at as string) < new Date(body.starts_at as string)).toBe(true);
  });

  it("offers only the modes that belong to the chosen game", async () => {
    mockApi({ "GET /api/me": { json: adminMe } });
    renderApp(routes, "/admin/events/new");

    const mode = await screen.findByLabelText("Mode");
    expect(within(mode).getAllByRole("option").map((o) => o.textContent)).toEqual(["5v5"]);

    await userEvent.selectOptions(screen.getByLabelText("Game"), "lol");
    expect(within(mode).getAllByRole("option").map((o) => o.textContent)).toEqual(["ARAM Mayhem", "Summoner's Rift"]);
    await userEvent.selectOptions(screen.getByLabelText("Game"), "tft");
    expect(within(mode).getAllByRole("option").map((o) => o.textContent)).toEqual(["Solo", "Double Up"]);
  });

  it("shows the server's validation errors next to the fields", async () => {
    mockApi({
      "GET /api/me": { json: adminMe },
      "POST /api/admin/events": { status: 422, json: { message: "invalid", errors: { title: ["The title field is required."], capacity: ["Capacity must be between 1 and 1000."] } } },
    });
    renderApp(routes, "/admin/events/new");

    await userEvent.click(await screen.findByRole("button", { name: "Create draft" }));

    expect(await screen.findByText("The title field is required.")).toBeInTheDocument();
    expect(screen.getByText("Capacity must be between 1 and 1000.")).toBeInTheDocument();
    expect(screen.getByLabelText("Title")).toHaveAttribute("aria-invalid", "true");
    expect(screen.getByRole("alert")).toHaveTextContent("Fix the highlighted fields.");
  });

  it("does not send the request when a date is missing", async () => {
    const api = mockApi({ "GET /api/me": { json: adminMe } });
    renderApp(routes, "/admin/events/new");

    await userEvent.clear(await screen.findByLabelText("Starts"));
    await userEvent.click(screen.getByRole("button", { name: "Create draft" }));

    expect(await screen.findByText("Choose a date and time.")).toBeInTheDocument();
    expect(api.calls.some((c) => c.key === "POST /api/admin/events")).toBe(false);
  });
});

describe("managing one event", () => {
  const routes = [{ path: "/admin/events/:id", element: <AdminEventPage /> }, { path: "/admin", element: <p>event list</p> }];
  const REGS = "GET /api/admin/events/7/registrations";

  const base = (event = makeAdminEvent(), regs = [makeAdminReg(1, "Alice", "pending"), makeAdminReg(2, "Bob", "registered")]) => ({
    "GET /api/me": { json: adminMe },
    "GET /api/admin/events/7": { json: { data: event } },
    [REGS]: { json: paged(regs) },
  });

  it("lists registrations with the in-game name organizers need", async () => {
    mockApi(base());
    renderApp(routes, "/admin/events/7");

    expect(await screen.findByText("Alice#0001")).toBeInTheDocument();
    expect(screen.getByText("Discord: alice_d")).toBeInTheDocument();
    expect(screen.getByText("Waiting for approval")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Alice" })).toHaveAttribute("href", "/players/alice");
  });

  it("flags players with no linked game account", async () => {
    mockApi(base(makeAdminEvent(), [makeAdminReg(1, "Alice", "pending", { game_account: null })]));
    renderApp(routes, "/admin/events/7");
    expect(await screen.findByText("none linked")).toBeInTheDocument();
  });

  it("approves a pending player with one request, then reloads the list", async () => {
    let approved = false;
    const api = mockApi({
      ...base(),
      [REGS]: () => ({ json: paged([makeAdminReg(1, "Alice", approved ? "registered" : "pending"), makeAdminReg(2, "Bob", "registered")]) }),
      "PATCH /api/admin/events/7/registrations/1": () => { approved = true; return { json: { data: makeAdminReg(1, "Alice", "registered") } }; },
    });
    renderApp(routes, "/admin/events/7");

    await userEvent.click(await screen.findByRole("button", { name: "Approve Alice" }));

    await waitFor(() => expect(screen.queryByRole("button", { name: "Approve Alice" })).not.toBeInTheDocument());
    const patch = api.calls.find((c) => c.key === "PATCH /api/admin/events/7/registrations/1")!;
    expect(patch.body).toEqual({ action: "approve" });
  });

  it("asks before declining, and does nothing if the organizer says no", async () => {
    const api = mockApi({ ...base(), "PATCH /api/admin/events/7/registrations/1": { json: { data: makeAdminReg(1, "Alice", "rejected") } } });
    vi.stubGlobal("confirm", vi.fn(() => false));
    renderApp(routes, "/admin/events/7");

    await userEvent.click(await screen.findByRole("button", { name: "Decline Alice" }));

    expect(window.confirm).toHaveBeenCalled();
    expect(api.calls.some((c) => c.key.startsWith("PATCH /api/admin/events/7/registrations"))).toBe(false);
  });

  it("declines after confirmation", async () => {
    const api = mockApi({ ...base(), "PATCH /api/admin/events/7/registrations/1": { json: { data: makeAdminReg(1, "Alice", "rejected") } } });
    vi.stubGlobal("confirm", vi.fn(() => true));
    renderApp(routes, "/admin/events/7");

    await userEvent.click(await screen.findByRole("button", { name: "Decline Alice" }));

    await waitFor(() => expect(api.calls.find((c) => c.key === "PATCH /api/admin/events/7/registrations/1")?.body).toEqual({ action: "reject" }));
  });

  it("shows the API's refusal, for example promoting into a full event", async () => {
    mockApi({
      ...base(makeAdminEvent(), [makeAdminReg(3, "Carol", "waitlisted")]),
      "PATCH /api/admin/events/7/registrations/3": { status: 422, json: { message: "The event is full. Raise the capacity or free a slot first." } },
    });
    renderApp(routes, "/admin/events/7");

    await userEvent.click(await screen.findByRole("button", { name: "Promote Carol" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("The event is full.");
  });

  it("offers each status only the actions that make sense", async () => {
    mockApi(base(makeAdminEvent(), [
      makeAdminReg(1, "Alice", "pending"), makeAdminReg(2, "Bob", "registered"), makeAdminReg(3, "Carol", "waitlisted"),
      makeAdminReg(4, "Dave", "checked_in"), makeAdminReg(5, "Erin", "cancelled"), makeAdminReg(6, "Finn", "rejected"),
    ]));
    renderApp(routes, "/admin/events/7");
    await screen.findByText("Alice#0001");

    const has = (name: string) => screen.queryByRole("button", { name }) !== null;
    expect(has("Check in Bob") && has("Remove Bob") && !has("Approve Bob")).toBe(true);
    expect(has("Promote Carol") && !has("Check in Carol")).toBe(true);
    expect(has("Undo check-in Dave") && !has("Check in Dave")).toBe(true);
    expect(["Approve Erin", "Remove Erin", "Decline Erin"].some(has)).toBe(false); // cancelled: nothing to do
    expect(has("Approve Finn")).toBe(true);                                         // a declined player can be restored
  });

  it("filters registrations by status through the API", async () => {
    const api = mockApi({ ...base(), [`${REGS}?status=pending`]: { json: paged([makeAdminReg(1, "Alice", "pending")]) } });
    renderApp(routes, "/admin/events/7");
    await screen.findByText("Bob#0001");

    await userEvent.selectOptions(screen.getByLabelText("Filter by status"), "pending");

    await waitFor(() => expect(screen.queryByText("Bob#0001")).not.toBeInTheDocument());
    expect(api.calls.map((c) => c.key)).toContain(`${REGS}?status=pending`);
  });

  it("publishes a draft, and drafts show no registrations", async () => {
    const api = mockApi({
      "GET /api/me": { json: adminMe },
      "GET /api/admin/events/7": { json: { data: makeAdminEvent({ status: "draft" }) } },
      "PATCH /api/admin/events/7/status": { json: { data: makeAdminEvent({ status: "published" }) } },
    });
    renderApp(routes, "/admin/events/7");

    expect(await screen.findByText("Registrations appear once the event is published.")).toBeInTheDocument();
    await userEvent.click(screen.getByRole("button", { name: "Publish" }));

    await waitFor(() => expect(api.calls.find((c) => c.key === "PATCH /api/admin/events/7/status")?.body).toEqual({ status: "published" }));
  });

  it("deletes a draft after confirmation and returns to the list", async () => {
    mockApi({
      "GET /api/me": { json: adminMe },
      "GET /api/admin/events/7": { json: { data: makeAdminEvent({ status: "draft" }) } },
      "DELETE /api/admin/events/7": { status: 204 },
    });
    vi.stubGlobal("confirm", vi.fn(() => true));
    renderApp(routes, "/admin/events/7");

    await userEvent.click(await screen.findByRole("button", { name: "Delete draft" }));
    expect(await screen.findByText("event list")).toBeInTheDocument();
  });

  it("locks a cancelled event: no save button, no status buttons", async () => {
    mockApi(base(makeAdminEvent({ status: "cancelled", registration_state: "cancelled" })));
    renderApp(routes, "/admin/events/7");

    expect(await screen.findByText("Finished and cancelled events can't be edited.")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Save changes" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /Publish|Cancel event|Mark finished/ })).not.toBeInTheDocument();
    expect(screen.getByLabelText("Title")).toBeDisabled();
  });

  it("saves edits with a PATCH and confirms", async () => {
    const api = mockApi({ ...base(makeAdminEvent({ starts_at: timeAt(7 * 24 * 3_600_000) })), "PATCH /api/admin/events/7": { json: { data: makeAdminEvent() } } });
    renderApp(routes, "/admin/events/7");

    const title = await screen.findByLabelText("Title");
    await userEvent.clear(title);
    await userEvent.type(title, "Renamed Cup");
    await userEvent.click(screen.getByRole("button", { name: "Save changes" }));

    expect(await screen.findByText("Saved.")).toBeInTheDocument();
    expect((api.calls.find((c) => c.key === "PATCH /api/admin/events/7")!.body as Record<string, unknown>).title).toBe("Renamed Cup");
  });

  it("handles an unknown event", async () => {
    mockApi({ "GET /api/me": { json: adminMe }, "GET /api/admin/events/7": { status: 404, json: { message: "Not found." } } });
    renderApp(routes, "/admin/events/7");
    expect(await screen.findByText("Event not found")).toBeInTheDocument();
  });
});

describe("audit log", () => {
  const routes = [{ path: "/admin/audit", element: <AdminAudit /> }];

  it("lists changes with who made them", async () => {
    mockApi({
      "GET /api/me": { json: adminMe },
      "GET /api/admin/audit-logs?page=1": {
        json: { data: [
          { id: 2, action: "registration.reject", subject_type: "event_registration", subject_id: 9, metadata: { from: "registered", to: "rejected" }, admin: { username: "boss", display_name: "Boss" }, created_at: timeAt(-60_000) },
          { id: 1, action: "admin.granted", subject_type: "user", subject_id: 3, metadata: null, admin: null, created_at: timeAt(-120_000) },
        ], meta: { current_page: 1, last_page: 1, total: 2 } },
      },
    });
    renderApp(routes, "/admin/audit");

    expect(await screen.findByText("registration.reject")).toBeInTheDocument();
    expect(screen.getByText("Boss")).toBeInTheDocument();
    expect(screen.getByText("System")).toBeInTheDocument();
    expect(screen.getByText(/"to":"rejected"/)).toBeInTheDocument();
  });

  it("shows an empty state", async () => {
    mockApi({ "GET /api/me": { json: adminMe }, "GET /api/admin/audit-logs?page=1": { json: paged([]) } });
    renderApp(routes, "/admin/audit");
    expect(await screen.findByText("Nothing has been recorded yet.")).toBeInTheDocument();
  });
});
