import { useSearchParams } from "react-router-dom";
import { formatFull } from "../../lib/time";
import type { AuditEntry, Paginated } from "../../lib/types";
import { useApiData } from "../../lib/useApiData";
import { StatePanel } from "../../design/StatePanel";

const summarize = (m: AuditEntry["metadata"]): string => {
  if (!m) return "";
  const text = JSON.stringify(m);
  return text.length > 140 ? `${text.slice(0, 137)}…` : text;
};

export default function AdminAudit() {
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get("page")) || 1);
  const { data, status, error, reload, initialLoading } = useApiData<Paginated<AuditEntry>>(`/api/admin/audit-logs?page=${page}`);

  return (
    <section className="mx-auto max-w-shell px-5 py-12 lg:px-10">
      <h1 className="border-b-[3px] border-ink pb-5 text-3xl sm:text-5xl">Audit log</h1>
      <p className="mt-3 text-sm text-dim">Every organizer change, newest first.</p>

      {status === "error" && !data && <StatePanel kind="error" title="Couldn't load the audit log" message={error?.message} onRetry={reload} />}
      {initialLoading && <StatePanel kind="loading" title="Loading the audit log" />}
      {data && data.data.length === 0 && <p className="py-10 text-lg text-dim">Nothing has been recorded yet.</p>}

      {data && data.data.length > 0 && (
        <div className="overflow-x-auto">
          <table className="mt-4 w-full min-w-[46rem] text-left">
            <caption className="sr-only">Administrative activity</caption>
            <thead>
              <tr className="border-b border-line text-sm text-dim">
                <th className="py-2 pr-4 font-semibold">When</th>
                <th className="py-2 pr-4 font-semibold">Who</th>
                <th className="py-2 pr-4 font-semibold">Action</th>
                <th className="py-2 font-semibold">Details</th>
              </tr>
            </thead>
            <tbody>
              {data.data.map((a) => (
                <tr key={a.id} className="border-b border-line align-top">
                  <td className="score py-3 pr-4 text-xs text-dim">{formatFull(a.created_at)}</td>
                  <td className="py-3 pr-4 text-sm font-semibold">{a.admin?.display_name ?? "System"}</td>
                  <td className="score py-3 pr-4 text-sm">{a.action}</td>
                  <td className="py-3 text-xs text-dim">
                    <span className="font-semibold text-ink">{a.subject_type}{a.subject_id ? ` #${a.subject_id}` : ""}</span>{" "}
                    <span className="score break-all">{summarize(a.metadata)}</span>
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
