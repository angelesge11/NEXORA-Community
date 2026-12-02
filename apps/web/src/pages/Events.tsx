import { useSearchParams } from "react-router-dom";
import { GAME_KEYS, GAME_META } from "../lib/constants";
import type { EventItem, Paginated } from "../lib/types";
import { useApiData } from "../lib/useApiData";
import { EventList } from "../features/events/EventList";
import { StatePanel } from "../design/StatePanel";
import { cx } from "../design/primitives";

const WHEN = [
  { key: "upcoming", label: "Upcoming" },
  { key: "ongoing", label: "Ongoing" },
  { key: "past", label: "Past" },
] as const;

const EMPTY: Record<string, string> = {
  upcoming: "No upcoming events yet. Check back soon.",
  ongoing: "Nothing is running right now.",
  past: "No finished events yet.",
};

export default function Events() {
  const [params, setParams] = useSearchParams();
  const when = WHEN.some((w) => w.key === params.get("when")) ? (params.get("when") as string) : "upcoming";
  const game = GAME_KEYS.includes(params.get("game") as never) ? (params.get("game") as string) : "";
  const page = Math.max(1, Number(params.get("page")) || 1);

  const path = `/api/events?when=${when}${game ? `&game=${game}` : ""}&page=${page}`;
  const { data, status, error, reload, initialLoading } = useApiData<Paginated<EventItem>>(path);

  const update = (next: Record<string, string>) => {
    const merged = new URLSearchParams(params);
    for (const [k, v] of Object.entries(next)) (v ? merged.set(k, v) : merged.delete(k));
    setParams(merged);
  };

  return (
    <section className="mx-auto max-w-shell px-5 py-14 lg:px-10">
      <div className="flex flex-wrap items-end justify-between gap-6 border-b-[3px] border-ink pb-6">
        <h1 className="text-4xl sm:text-6xl">Events</h1>
        <div className="flex flex-wrap items-center gap-3">
          <div role="group" aria-label="When" className="flex gap-2">
            {WHEN.map((w) => (
              <button
                key={w.key}
                aria-pressed={when === w.key}
                onClick={() => update({ when: w.key === "upcoming" ? "" : w.key, page: "" })}
                className={cx("pop border-2 px-4 py-2 font-display text-base shadow-none", when === w.key ? "bg-pri" : "bg-card hover:bg-wash")}
              >
                {w.label}
              </button>
            ))}
          </div>
          <label className="sr-only" htmlFor="game-filter">Game</label>
          <select id="game-filter" value={game} onChange={(e) => update({ game: e.target.value, page: "" })}
            className="rounded-xl border-2 border-ink bg-card px-3 py-2.5 text-ink">
            <option value="">All games</option>
            {GAME_KEYS.map((g) => <option key={g} value={g}>{GAME_META[g].label}</option>)}
          </select>
        </div>
      </div>

      {status === "error" && <StatePanel kind="error" title="Couldn't load events" message={error?.message} onRetry={reload} />}
      {initialLoading && <StatePanel kind="loading" title="Loading events" />}
      {data && data.data.length === 0 && <p className="py-12 text-lg text-dim">{EMPTY[when]}</p>}
      {data && data.data.length > 0 && (
        <>
          <EventList events={data.data} />
          {data.meta.last_page > 1 && (
            <nav aria-label="Pagination" className="mt-6 flex items-center gap-4 text-sm">
              <button disabled={page <= 1} onClick={() => update({ page: page - 1 > 1 ? String(page - 1) : "" })} className="text-dim hover:text-ink disabled:opacity-40">Previous</button>
              <span className="score">{data.meta.current_page} / {data.meta.last_page}</span>
              <button disabled={page >= data.meta.last_page} onClick={() => update({ page: String(page + 1) })} className="text-dim hover:text-ink disabled:opacity-40">Next</button>
            </nav>
          )}
        </>
      )}
    </section>
  );
}
