import { Link } from "react-router-dom";
import { GAME_META } from "../../lib/constants";
import { formatWhen } from "../../lib/time";
import type { EventItem } from "../../lib/types";
import { cx, gameText } from "../../design/primitives";

/** Short status shown on a list row: "Open", "Full, waitlist open", "Opens soon", "Closed", "Cancelled", "Finished". */
export function listLabel(e: EventItem): { text: string; strong: boolean } {
  switch (e.registration_state) {
    case "open":
      return e.spots_left === 0 && !e.requires_approval ? { text: "Full, waitlist open", strong: false } : { text: "Open", strong: true };
    case "opens_later": return { text: "Opens soon", strong: false };
    case "closed": return { text: "Registration closed", strong: false };
    case "cancelled": return { text: "Cancelled", strong: false };
    default: return { text: "Finished", strong: false };
  }
}

export function EventList({ events }: { events: EventItem[] }) {
  return (
    <ul>
      {events.map((e) => {
        const label = listLabel(e);
        return (
          <li key={e.slug} className="border-b border-line">
            <Link to={`/events/${e.slug}`} className="grid grid-cols-[auto_1fr_auto] items-center gap-4 py-4 hover:bg-wash md:px-2">
              <span className="score w-28 text-sm text-dim sm:w-40">{formatWhen(e.starts_at)}</span>
              <span className="min-w-0">
                <span className="block truncate font-display text-xl leading-tight">{e.title}</span>
                <span className={cx("text-sm", gameText(GAME_META[e.game]?.accent ?? ""))}>{e.game_label} · {e.mode_label}</span>
              </span>
              <span className="text-right">
                <span className="score block text-sm">{e.registered_count}/{e.capacity}</span>
                <span className={cx("text-xs font-semibold", label.strong ? "text-ink" : "text-gold")}>{label.text}</span>
              </span>
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
