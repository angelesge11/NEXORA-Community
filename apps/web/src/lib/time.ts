// Every instant travels as ISO 8601 UTC. People see (and type) their own local time, with the zone named.
const SHORT = new Intl.DateTimeFormat(undefined, { weekday: "short", month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
// dateStyle/timeStyle cannot be combined with timeZoneName (it throws), so spell the parts out.
const FULL = new Intl.DateTimeFormat(undefined, { weekday: "long", year: "numeric", month: "long", day: "numeric", hour: "numeric", minute: "2-digit", timeZoneName: "short" });

export const localTimeZone = (): string => Intl.DateTimeFormat().resolvedOptions().timeZone;

/** "Sat, Dec 5, 7:00 PM" in the visitor's time zone. */
export function formatWhen(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? "" : SHORT.format(d);
}

/** "Saturday, December 5, 2026 at 7:00 PM GMT+8": always names the zone. */
export function formatFull(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? "" : FULL.format(d);
}

const pad = (n: number) => String(n).padStart(2, "0");

/** ISO instant -> value for <input type="datetime-local"> in the visitor's zone. */
export function toLocalInput(iso: string): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

/** <input type="datetime-local"> value (local time, no zone) -> ISO UTC. Empty or invalid input -> "". */
export function fromLocalInput(value: string): string {
  const d = new Date(value);
  return Number.isNaN(d.getTime()) ? "" : d.toISOString();
}
