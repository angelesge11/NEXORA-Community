import { useState } from "react";
import { Link, useParams } from "react-router-dom";
import { GAME_META } from "../lib/constants";
import { formatFull, localTimeZone } from "../lib/time";
import type { EventItem, Paginated, Participant, Registration } from "../lib/types";
import { ApiError } from "../lib/api";
import { useApiData } from "../lib/useApiData";
import { useAuth } from "../features/auth/AuthProvider";
import { RegistrationBox } from "../features/events/RegistrationBox";
import { Avatar } from "../design/Avatar";
import { StatePanel } from "../design/StatePanel";
import { cx, gameBg, gameText } from "../design/primitives";

export default function EventDetail() {
  const { slug = "" } = useParams();
  const { status: auth } = useAuth();
  const event = useApiData<{ data: EventItem }>(`/api/events/${slug}`);
  const participants = useApiData<Paginated<Participant>>(`/api/events/${slug}/participants`);
  const mine = useApiData<{ data: Registration | null }>(auth === "authenticated" ? `/api/events/${slug}/registration` : null);
  const [override, setOverride] = useState<Registration | null | undefined>(undefined);

  if (event.initialLoading) return <StatePanel kind="loading" title="Loading event" />;
  if (event.status === "error" && !event.data) {
    return event.error instanceof ApiError && event.error.status === 404
      ? <StatePanel kind="empty" title="Event not found" message="It may have been removed or isn't published yet." />
      : <StatePanel kind="error" title="Couldn't load this event" message={event.error?.message} onRetry={event.reload} />;
  }
  if (!event.data) return null;

  const e = event.data.data;
  const accent = GAME_META[e.game]?.accent ?? "";
  const registration = override !== undefined ? override : (mine.data?.data ?? null);
  const people = participants.data?.data ?? [];

  const facts: Array<[string, string]> = [
    ["Starts", formatFull(e.starts_at)],
    ["Registration closes", formatFull(e.registration_closes_at)],
    ["Check-in opens", formatFull(e.check_in_opens_at)],
    ["Entry", e.requires_approval ? "Organizers approve each entry" : "Open: first come, first served"],
  ];

  return (
    <article className="mx-auto max-w-shell px-5 py-14 lg:px-10">
      <Link to="/events" className="text-sm font-semibold text-dim hover:text-ink">All events</Link>

      <div className="mt-4 grid grid-cols-[6px_1fr] gap-5">
        <span className={cx("rounded-full", gameBg(accent))} aria-hidden="true" />
        <div>
          <p className={cx("text-sm font-semibold", gameText(accent))}>{e.game_label} · {e.mode_label}</p>
          <h1 className="sticker break-words text-[clamp(2rem,6vw,4.5rem)] leading-[1.02]">{e.title}</h1>
          <p className="score mt-3 text-sm text-dim">{e.registered_count}/{e.capacity} registered{e.waitlist_count > 0 ? ` · ${e.waitlist_count} on the waitlist` : ""}</p>
        </div>
      </div>

      <div className="mt-12 grid gap-12 lg:grid-cols-[1.4fr_1fr]">
        <div>
          {e.description && <p className="max-w-2xl whitespace-pre-line text-lg">{e.description}</p>}
          <dl className="mt-8 grid gap-px border-y border-line sm:grid-cols-2">
            {facts.map(([k, v]) => (
              <div key={k} className="border-b border-line py-3 sm:odd:pr-6 sm:[&:nth-last-child(-n+2)]:border-b-0">
                <dt className="text-sm text-dim">{k}</dt>
                <dd className="mt-1 font-semibold">{v}</dd>
              </div>
            ))}
          </dl>
          <p className="mt-3 text-xs text-dim">Times are shown in your time zone ({localTimeZone()}).</p>

          <section className="mt-14" aria-labelledby="who-h">
            <h2 id="who-h" className="mb-3 border-b-[3px] border-ink pb-3 text-2xl">Registered players</h2>
            {participants.initialLoading && <p className="text-dim">Loading players…</p>}
            {participants.status === "error" && !participants.data && <p role="alert" className="text-pinkdeep">Couldn't load the player list.</p>}
            {participants.data && people.length === 0 && <p className="text-dim">Nobody has registered yet.</p>}
            <ul>
              {people.map((p) => (
                <li key={p.username} className="border-b border-line">
                  <Link to={`/players/${p.username}`} className="flex items-center gap-3 py-3 hover:bg-wash md:px-2">
                    <Avatar name={p.display_name} src={p.avatar_url} size={36} />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-display text-lg leading-none">{p.display_name}</span>
                      <span className="score text-xs text-dim">@{p.username}</span>
                    </span>
                    {p.checked_in && <span className="text-sm font-semibold text-gold">Checked in</span>}
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        </div>

        <aside>
          <RegistrationBox
            event={e}
            registration={registration}
            registrationLoading={mine.initialLoading}
            onChanged={(r) => { setOverride(r); event.reload(); participants.reload(); }}
          />
        </aside>
      </div>
    </article>
  );
}
