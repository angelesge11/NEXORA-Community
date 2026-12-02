import { useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { api, ApiError } from "../../lib/api";
import type { AdminEvent } from "../../lib/types";
import { useApiData } from "../../lib/useApiData";
import { AdminRegistrations } from "../../features/admin/AdminRegistrations";
import { EventForm, type EventPayload } from "../../features/admin/EventForm";
import { smallButton } from "../../design/forms";
import { StatePanel } from "../../design/StatePanel";

export default function AdminEventPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const event = useApiData<{ data: AdminEvent }>(`/api/admin/events/${id}`);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  if (event.initialLoading) return <StatePanel kind="loading" title="Loading event" />;
  if (event.status === "error" && !event.data) {
    return event.error?.status === 404
      ? <StatePanel kind="empty" title="Event not found" />
      : <StatePanel kind="error" title="Couldn't load this event" message={event.error?.message} onRetry={event.reload} />;
  }
  if (!event.data) return null;

  const e = event.data.data;
  const locked = e.status === "cancelled" || e.status === "completed";

  async function guarded(fn: () => Promise<void>) {
    setBusy(true); setError(null);
    try { await fn(); } catch (err) { setError(err instanceof ApiError ? err.message : "Something went wrong."); } finally { setBusy(false); }
  }

  const changeStatus = (to: "published" | "cancelled" | "completed", confirm?: string) => {
    if (confirm && !window.confirm(confirm)) return;
    void guarded(async () => { await api(`/api/admin/events/${e.id}/status`, { method: "PATCH", body: { status: to } }); event.reload(); });
  };

  const remove = () => {
    if (!window.confirm("Delete this draft? This can't be undone.")) return;
    void guarded(async () => { await api(`/api/admin/events/${e.id}`, { method: "DELETE" }); navigate("/admin"); });
  };

  async function save(payload: EventPayload) {
    await api(`/api/admin/events/${e.id}`, { method: "PATCH", body: payload });
    event.reload();
  }

  return (
    <div className="mx-auto max-w-shell px-5 py-12 lg:px-10">
      <Link to="/admin" className="text-sm font-semibold text-dim hover:text-ink">All events</Link>

      <header className="mt-3 flex flex-wrap items-end justify-between gap-4 border-b-[3px] border-ink pb-5">
        <div>
          <p className="text-sm font-semibold capitalize text-dim">{e.status} · {e.game_label} · {e.mode_label}</p>
          <h1 className="text-3xl sm:text-5xl">{e.title}</h1>
          <p className="score mt-2 text-sm text-dim">{e.registered_count}/{e.capacity} registered · {e.pending_count} pending · {e.waitlist_count} waitlisted</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {e.status !== "draft" && <Link to={`/events/${e.slug}`} className={smallButton}>View public page</Link>}
          {e.status === "draft" && <button className={smallButton} disabled={busy} onClick={() => changeStatus("published")}>Publish</button>}
          {e.status === "published" && <button className={smallButton} disabled={busy} onClick={() => changeStatus("completed", "Mark this event as finished?")}>Mark finished</button>}
          {(e.status === "draft" || e.status === "published") && <button className={smallButton} disabled={busy} onClick={() => changeStatus("cancelled", "Cancel this event? Players will see it as cancelled.")}>Cancel event</button>}
          {e.status === "draft" && <button className={smallButton} disabled={busy} onClick={remove}>Delete draft</button>}
        </div>
      </header>

      {error && <p role="alert" className="mt-4 text-pinkdeep">{error}</p>}

      <div className="mt-10 grid gap-14 xl:grid-cols-[1fr_1.4fr]">
        <section aria-labelledby="details-h">
          <h2 id="details-h" className="mb-5 text-2xl">Details</h2>
          <EventForm key={e.id + e.title + e.status} initial={e} locked={locked} submitLabel="Save changes" onSubmit={save} />
        </section>

        {e.status === "draft"
          ? <section><h2 className="mb-5 text-2xl">Registrations</h2><p className="text-dim">Registrations appear once the event is published.</p></section>
          : <AdminRegistrations eventId={e.id} onChanged={event.reload} />}
      </div>
    </div>
  );
}
