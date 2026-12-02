import { Link, useSearchParams } from "react-router-dom";
import { GAME_META } from "../../lib/constants";
import { formatWhen } from "../../lib/time";
import type { AdminEvent, Paginated } from "../../lib/types";
import { useApiData } from "../../lib/useApiData";
import { StatePanel } from "../../design/StatePanel";
import { ButtonLink, cx, gameText } from "../../design/primitives";

export default function AdminEvents() {
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get("page")) || 1);
  const { data, status, error, reload, initialLoading } = useApiData<Paginated<AdminEvent>>(`/api/admin/events?page=${page}`);

  return (
    <section className="mx-auto max-w-shell px-5 py-12 lg:px-10">
      <div className="flex flex-wrap items-end justify-between gap-4 border-b-[3px] border-ink pb-5">
        <h1 className="text-3xl sm:text-5xl">Events</h1>
        <ButtonLink to="/admin/events/new">New event</ButtonLink>
      </div>

      {status === "error" && !data && <StatePanel kind="error" title="Couldn't load events" message={error?.message} onRetry={reload} />}
      {initialLoading && <StatePanel kind="loading" title="Loading events" />}
      {data && data.data.length === 0 && <p className="py-10 text-lg text-dim">No events yet. Create the first one.</p>}

      {data && data.data.length > 0 && (
        <div className="overflow-x-auto">
          <table className="mt-4 w-full min-w-[46rem] text-left">
            <caption className="sr-only">All events</caption>
            <thead>
              <tr className="border-b border-line text-sm text-dim">
                <th className="py-2 pr-4 font-semibold">Event</th>
                <th className="py-2 pr-4 font-semibold">Status</th>
                <th className="py-2 pr-4 font-semibold">Starts</th>
                <th className="py-2 pr-4 font-semibold">Players</th>
                <th className="py-2 font-semibold">Needs attention</th>
              </tr>
            </thead>
            <tbody>
              {data.data.map((e) => (
                <tr key={e.id} className="border-b border-line">
                  <td className="py-3 pr-4">
                    <Link to={`/admin/events/${e.id}`} className="font-display text-xl leading-tight hover:text-pinkdeep">{e.title}</Link>
                    <div className={cx("text-sm", gameText(GAME_META[e.game]?.accent ?? ""))}>{e.game_label} · {e.mode_label}</div>
                  </td>
                  <td className="py-3 pr-4 text-sm font-semibold capitalize">{e.status}</td>
                  <td className="score py-3 pr-4 text-sm">{formatWhen(e.starts_at)}</td>
                  <td className="score py-3 pr-4 text-sm">{e.registered_count}/{e.capacity}</td>
                  <td className="py-3 text-sm">
                    {e.pending_count > 0 && <span className="mr-3 font-semibold text-gold">{e.pending_count} pending</span>}
                    {e.waitlist_count > 0 && <span className="text-dim">{e.waitlist_count} waitlisted</span>}
                    {e.pending_count === 0 && e.waitlist_count === 0 && <span className="text-dim">None</span>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {data && data.meta.last_page > 1 && (
        <nav aria-label="Pagination" className="mt-6 flex items-center gap-4 text-sm">
          <button disabled={page <= 1} onClick={() => setParams(page - 1 > 1 ? { page: String(page - 1) } : {})} className="text-dim hover:text-ink disabled:opacity-40">Previous</button>
          <span className="score">{data.meta.current_page} / {data.meta.last_page}</span>
          <button disabled={page >= data.meta.last_page} onClick={() => setParams({ page: String(page + 1) })} className="text-dim hover:text-ink disabled:opacity-40">Next</button>
        </nav>
      )}
    </section>
  );
}
