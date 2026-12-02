import { useState } from "react";
import { Link } from "react-router-dom";
import { api, ApiError } from "../../lib/api";
import { formatFull } from "../../lib/time";
import type { EventItem, Registration } from "../../lib/types";
import { useAuth } from "../auth/AuthProvider";
import { SakugaButton } from "../sakuga/SakugaButton";
import { useSakuga } from "../sakuga/SakugaProvider";
import { ButtonLink, Panel } from "../../design/primitives";

type Busy = "join" | "cancel" | "checkin" | null;
const ACTIVE = ["pending", "registered", "waitlisted", "checked_in"];

/** Everything a player can do about one event, for every status they can be in. The API enforces all the rules; this only presents them. */
export function RegistrationBox({
  event, registration, registrationLoading, onChanged,
}: { event: EventItem; registration: Registration | null; registrationLoading: boolean; onChanged: (r: Registration) => void }) {
  const { status: auth } = useAuth();
  const { toast } = useSakuga();
  const [busy, setBusy] = useState<Busy>(null);
  const [error, setError] = useState<string | null>(null);

  async function run(kind: Exclude<Busy, null>, path: string, method: "POST" | "DELETE", success: string) {
    setBusy(kind); setError(null);
    try {
      const res = await api<{ data: Registration }>(path, { method });
      onChanged(res.data);
      toast(success);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Something went wrong.");
    } finally {
      setBusy(null);
    }
  }

  const base = `/api/events/${event.slug}/registration`;
  const open = event.registration_state === "open";
  const current = registration && ACTIVE.includes(registration.status) ? registration : null;
  const checkInOpen = Date.now() >= new Date(event.check_in_opens_at).getTime();

  let body: React.ReactNode;

  if (event.registration_state === "cancelled") {
    body = <p>This event was cancelled.</p>;
  } else if (event.registration_state === "completed") {
    body = <p>This event has finished.</p>;
  } else if (auth === "loading" || (auth === "authenticated" && registrationLoading)) {
    body = <p className="text-dim">Checking your registration…</p>;
  } else if (current) {
    body = (
      <>
        <p className="font-display text-2xl">
          {current.status === "pending" && "Request sent"}
          {current.status === "registered" && "You're registered"}
          {current.status === "waitlisted" && `You're on the waitlist${current.waitlist_position ? ` (#${current.waitlist_position})` : ""}`}
          {current.status === "checked_in" && "You're checked in"}
        </p>
        <p className="mt-2 text-sm text-dim">
          {current.status === "pending" && "An organizer will review your request."}
          {current.status === "registered" && `Check-in opens ${formatFull(event.check_in_opens_at)}.`}
          {current.status === "waitlisted" && "If a slot opens you are moved up automatically, in the order people joined."}
          {current.status === "checked_in" && "See you in the lobby."}
        </p>
        <div className="mt-5 flex flex-wrap items-center gap-3">
          {current.status === "registered" && (
            <SakugaButton disabled={!checkInOpen || busy !== null} onClick={() => run("checkin", `${base}/check-in`, "POST", "Checked in!")}>
              {busy === "checkin" ? "Checking in…" : "Check in"}
            </SakugaButton>
          )}
          {open && (
            <SakugaButton variant="secondary" disabled={busy !== null} onClick={() => run("cancel", base, "DELETE", "Registration cancelled")}>
              {busy === "cancel" ? "Cancelling…" : "Cancel registration"}
            </SakugaButton>
          )}
        </div>
        {current.status === "registered" && !checkInOpen && <p className="mt-3 text-sm text-dim">Check-in isn't open yet.</p>}
        {!open && <p className="mt-3 text-sm text-dim">Registration is closed. Contact an organizer if you need to be removed.</p>}
      </>
    );
  } else if (registration?.status === "rejected") {
    body = <p>Your registration for this event was declined.</p>;
  } else if (event.registration_state === "opens_later") {
    body = <p>Registration opens {formatFull(event.registration_opens_at)}.</p>;
  } else if (event.registration_state === "closed") {
    body = <p>Registration closed {formatFull(event.registration_closes_at)}.</p>;
  } else if (auth !== "authenticated") {
    body = (
      <>
        <p>Sign in with Discord to register for this event.</p>
        <ButtonLink to="/sign-in" className="mt-5">Sign in</ButtonLink>
      </>
    );
  } else {
    const label = event.requires_approval ? "Request to join" : event.spots_left === 0 ? "Join waitlist" : "Register";
    body = (
      <>
        <p className="text-sm text-dim">
          {event.requires_approval
            ? "Organizers approve entries for this event."
            : event.spots_left === 0
              ? "The event is full. You'll join the waitlist and move up if a slot opens."
              : `${event.spots_left} ${event.spots_left === 1 ? "slot" : "slots"} left.`}
        </p>
        <div className="mt-5">
          <SakugaButton disabled={busy !== null} onClick={() => run("join", base, "POST", event.requires_approval ? "Request sent!" : "You're in!")}>
            {busy === "join" ? "Working…" : label}
          </SakugaButton>
        </div>
      </>
    );
  }

  return (
    <Panel>
      <div className="p-6">
        <h2 className="mb-4 text-xl">Your registration</h2>
        {body}
        {error && (
          <p role="alert" className="mt-4 text-sm text-pinkdeep">
            {error}{" "}
            {error.startsWith("Link your") && <Link to="/account" className="font-semibold underline underline-offset-4">Open your profile</Link>}
          </p>
        )}
      </div>
    </Panel>
  );
}
