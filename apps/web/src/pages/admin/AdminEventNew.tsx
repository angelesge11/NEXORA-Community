import { useNavigate } from "react-router-dom";
import { api } from "../../lib/api";
import type { AdminEvent } from "../../lib/types";
import { EventForm, type EventPayload } from "../../features/admin/EventForm";

export default function AdminEventNew() {
  const navigate = useNavigate();

  async function create(payload: EventPayload) {
    const res = await api<{ data: AdminEvent }>("/api/admin/events", { method: "POST", body: payload });
    navigate(`/admin/events/${res.data.id}`);
  }

  return (
    <section className="mx-auto max-w-3xl px-5 py-12 lg:px-10">
      <h1 className="mb-2 text-3xl sm:text-5xl">New event</h1>
      <p className="mb-8 text-dim">It starts as a draft that only organizers can see. Publish it when it's ready.</p>
      <EventForm submitLabel="Create draft" onSubmit={create} />
    </section>
  );
}
