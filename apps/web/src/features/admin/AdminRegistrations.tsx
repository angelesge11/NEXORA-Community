import { useState } from "react";
import { Link } from "react-router-dom";
import { api, ApiError } from "../../lib/api";
import { REGISTRATION_STATUS_LABEL } from "../../lib/constants";
import { formatWhen } from "../../lib/time";
import type { AdminRegistration, Paginated, RegistrationStatus } from "../../lib/types";
import { useApiData } from "../../lib/useApiData";
import { Avatar } from "../../design/Avatar";
import { fieldClass, smallButton } from "../../design/forms";
import { StatePanel } from "../../design/StatePanel";

interface Act { action: string; label: string; confirm?: string }

/** What an organizer can do from each status. The API re-checks every transition; this only decides which buttons to show. */
const ACTIONS: Record<RegistrationStatus, Act[]> = {
  pending: [{ action: "approve", label: "Approve" }, { action: "reject", label: "Decline", confirm: "Decline this player?" }],
  waitlisted: [{ action: "promote", label: "Promote" }, { action: "reject", label: "Decline", confirm: "Decline this player?" }, { action: "remove", label: "Remove", confirm: "Remove this player?" }],
  registered: [{ action: "check_in", label: "Check in" }, { action: "reject", label: "Decline", confirm: "Decline this player?" }, { action: "remove", label: "Remove", confirm: "Remove this player and free the slot?" }],
  checked_in: [{ action: "undo_check_in", label: "Undo check-in" }, { action: "remove", label: "Remove", confirm: "Remove this player and free the slot?" }],
  rejected: [{ action: "approve", label: "Approve" }],
  cancelled: [],
};

const FILTERS: Array<[string, string]> = [["", "All"], ["pending", "Pending"], ["registered", "Registered"], ["waitlisted", "Waitlisted"], ["checked_in", "Checked in"], ["rejected", "Declined"], ["cancelled", "Cancelled"]];

export function AdminRegistrations({ eventId, onChanged }: { eventId: number; onChanged: () => void }) {
  const [filter, setFilter] = useState("");
  const [busyId, setBusyId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const list = useApiData<Paginated<AdminRegistration>>(`/api/admin/events/${eventId}/registrations${filter ? `?status=${filter}` : ""}`);

  async function act(row: AdminRegistration, a: Act) {
    if (a.confirm && !window.confirm(a.confirm)) return;
    setBusyId(row.id); setError(null);
    try {
      await api(`/api/admin/events/${eventId}/registrations/${row.id}`, { method: "PATCH", body: { action: a.action } });
      list.reload();   // an action can promote someone else, so reload the whole list
      onChanged();     // and the event's counts
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Something went wrong.");
    } finally {
      setBusyId(null);
    }
  }

  return (
    <section aria-labelledby="regs-h">
      <div className="mb-3 flex flex-wrap items-end justify-between gap-4 border-b-[3px] border-ink pb-3">
        <h2 id="regs-h" className="text-2xl">Registrations</h2>
        <div>
          <label htmlFor="reg-filter" className="sr-only">Filter by status</label>
          <select id="reg-filter" className={fieldClass + " mt-0 w-auto"} value={filter} onChange={(e) => setFilter(e.target.value)}>
            {FILTERS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
      </div>

      {error && <p role="alert" className="mb-3 text-sm text-pinkdeep">{error}</p>}
      {list.initialLoading && <p className="text-dim">Loading registrations…</p>}
      {list.status === "error" && !list.data && <StatePanel kind="error" title="Couldn't load registrations" message={list.error?.message} onRetry={list.reload} />}
      {list.data && list.data.data.length === 0 && <p className="text-dim">No registrations{filter ? " with that status" : " yet"}.</p>}

      {list.data && list.data.data.length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[44rem] text-left">
            <caption className="sr-only">Registrations for this event</caption>
            <thead>
              <tr className="border-b border-line text-sm text-dim">
                <th className="py-2 pr-4 font-semibold">Player</th>
                <th className="py-2 pr-4 font-semibold">In-game name</th>
                <th className="py-2 pr-4 font-semibold">Status</th>
                <th className="py-2 pr-4 font-semibold">Joined</th>
                <th className="py-2 font-semibold"><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {list.data.data.map((r) => (
                <tr key={r.id} className="border-b border-line align-middle">
                  <td className="py-3 pr-4">
                    <div className="flex items-center gap-3">
                      <Avatar name={r.player.display_name ?? "?"} src={r.player.avatar_url} size={32} />
                      <div className="min-w-0">
                        {r.player.username
                          ? <Link to={`/players/${r.player.username}`} className="font-semibold hover:text-pinkdeep">{r.player.display_name}</Link>
                          : <span className="font-semibold">{r.player.display_name}</span>}
                        <div className="score text-xs text-dim">Discord: {r.player.discord_username}</div>
                      </div>
                    </div>
                  </td>
                  <td className="score py-3 pr-4 text-sm">{r.player.game_account ?? <span className="text-pinkdeep">none linked</span>}</td>
                  <td className="py-3 pr-4 text-sm font-semibold">
                    {REGISTRATION_STATUS_LABEL[r.status] ?? r.status}{r.waitlist_position ? ` #${r.waitlist_position}` : ""}
                  </td>
                  <td className="score py-3 pr-4 text-xs text-dim">{formatWhen(r.queued_at)}</td>
                  <td className="py-3">
                    <div className="flex flex-wrap gap-2">
                      {ACTIONS[r.status].map((a) => (
                        <button key={a.action} className={smallButton} disabled={busyId !== null} onClick={() => void act(r, a)} aria-label={`${a.label} ${r.player.display_name ?? "player"}`}>
                          {a.label}
                        </button>
                      ))}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
