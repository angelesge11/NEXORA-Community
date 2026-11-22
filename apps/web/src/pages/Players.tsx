import { useCallback, useEffect, useState, type FormEvent } from "react";
import { Link } from "react-router-dom";
import { api, ApiError } from "../lib/api";
import type { Paginated, PlayerProfile } from "../lib/types";
import { Avatar } from "../design/Avatar";
import { StatePanel } from "../design/StatePanel";
import { SakugaButton } from "../features/sakuga/SakugaButton";
import { gameBg } from "../design/primitives";
import { GAME_META } from "../lib/constants";

export default function Players() {
  const [input, setInput] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Paginated<PlayerProfile> | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setData(null); setError(null);
    try {
      const qs = new URLSearchParams({ page: String(page), ...(search ? { search } : {}) });
      setData(await api<Paginated<PlayerProfile>>(`/api/players?${qs}`));
    } catch (e) { setError(e instanceof ApiError ? e.message : "Something went wrong."); }
  }, [page, search]);

  useEffect(() => { void load(); }, [load]);

  function submit(e: FormEvent) { e.preventDefault(); setPage(1); setSearch(input.trim()); }

  return (
    <section className="mx-auto max-w-shell px-5 py-14 lg:px-10">
      <div className="flex flex-wrap items-end justify-between gap-6 border-b border-line pb-6">
        <h1 className="text-4xl sm:text-6xl">Players</h1>
        <form onSubmit={submit} role="search" className="flex gap-2">
          <label htmlFor="player-search" className="sr-only">Search players</label>
          <input id="player-search" value={input} onChange={(e) => setInput(e.target.value)} placeholder="Search by name"
            className="w-56 rounded-xl border-2 border-ink bg-card px-3 py-2.5 placeholder:text-dim/60 focus:shadow-[3px_4px_0_#B8B3FF]" />
          <SakugaButton type="submit">Search</SakugaButton>
        </form>
      </div>

      {error && <StatePanel kind="error" title="Couldn't load players" message={error} onRetry={load} />}
      {!error && !data && <StatePanel kind="loading" title="Loading players" />}
      {data && data.data.length === 0 && (
        <p className="py-12 text-lg text-dim">{search ? `No players match "${search}".` : "No players yet. Be the first to sign in."}</p>
      )}
      {data && data.data.length > 0 && (
        <>
          <ul>
            {data.data.map((p) => (
              <li key={p.username} className="border-b border-line">
                <Link to={`/players/${p.username}`} className="flex items-center gap-4 py-4 hover:bg-wash md:px-2">
                  <Avatar name={p.display_name} src={p.avatar_url} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-display text-2xl leading-none">{p.display_name}</span>
                    <span className="score text-xs text-dim">@{p.username}</span>
                  </span>
                  <span className="hidden items-center gap-1.5 sm:flex" aria-label="Linked games">
                    {p.game_accounts.map((a) => <span key={a.game} title={GAME_META[a.game].label} className={`h-3 w-3 ${gameBg(GAME_META[a.game].accent)}`} />)}
                  </span>
                  <span className="score w-12 text-right text-sm text-dim">{p.region ?? ""}</span>
                </Link>
              </li>
            ))}
          </ul>
          {data.meta.last_page > 1 && (
            <nav aria-label="Pagination" className="mt-6 flex items-center gap-4 text-sm">
              <button disabled={page <= 1} onClick={() => setPage(page - 1)} className="text-dim hover:text-ink disabled:opacity-40">Previous</button>
              <span className="score">{data.meta.current_page} / {data.meta.last_page}</span>
              <button disabled={page >= data.meta.last_page} onClick={() => setPage(page + 1)} className="text-dim hover:text-ink disabled:opacity-40">Next</button>
            </nav>
          )}
        </>
      )}
    </section>
  );
}
