import { useCallback, useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { api, ApiError } from "../lib/api";
import { GAME_META } from "../lib/constants";
import type { PlayerProfile } from "../lib/types";
import { Avatar } from "../design/Avatar";
import { StatePanel } from "../design/StatePanel";
import { cx, gameBg, gameText } from "../design/primitives";

type State = { kind: "loading" } | { kind: "notfound" } | { kind: "error"; message: string } | { kind: "ready"; profile: PlayerProfile };

export default function PlayerProfilePage() {
  const { username = "" } = useParams();
  const [state, setState] = useState<State>({ kind: "loading" });

  const load = useCallback(async () => {
    setState({ kind: "loading" });
    try {
      const res = await api<{ data: PlayerProfile }>(`/api/players/${encodeURIComponent(username)}`);
      setState({ kind: "ready", profile: res.data });
    } catch (e) {
      if (e instanceof ApiError && e.status === 404) setState({ kind: "notfound" });
      else setState({ kind: "error", message: e instanceof ApiError ? e.message : "Something went wrong." });
    }
  }, [username]);

  useEffect(() => { void load(); }, [load]);

  if (state.kind === "loading") return <StatePanel kind="loading" title="Loading player" />;
  if (state.kind === "notfound") return <StatePanel kind="empty" title="Player not found" message={`Nobody is registered as "${username}".`} />;
  if (state.kind === "error") return <StatePanel kind="error" title="Couldn't load this player" message={state.message} onRetry={load} />;

  const p = state.profile;
  return (
    <article className="mx-auto max-w-shell px-5 py-14 lg:px-10">
      <div className="grid gap-10 lg:grid-cols-[auto_1fr] lg:items-end">
        <Avatar name={p.display_name} src={p.avatar_url} size={168} />
        <div>
          <p className="score text-sm text-dim">@{p.username}{p.region && <> · <span className="text-ink">{p.region}</span></>}</p>
          <h1 className="sticker break-words text-[clamp(2.25rem,7vw,5.5rem)] leading-[1]">{p.display_name}</h1>
          <p className="mt-2 text-sm text-dim">Member since {new Date(p.member_since).toLocaleDateString(undefined, { year: "numeric", month: "long" })}</p>
        </div>
      </div>

      {p.bio && <p className="mt-8 max-w-2xl rounded-xl border-2 border-ink bg-card px-4 py-3 text-lg shadow-[3px_4px_0_#B8B3FF]">{p.bio}</p>}

      <div className="mt-14 grid gap-12 lg:grid-cols-[1fr_1fr]">
        <section aria-labelledby="accounts-h">
          <h2 id="accounts-h" className="mb-3 border-b-[3px] border-ink pb-3 text-2xl">Game accounts</h2>
          {p.game_accounts.length === 0 ? (
            <p className="text-dim">No game accounts linked yet.</p>
          ) : (
            <ul>
              {p.game_accounts.map((a) => {
                const m = GAME_META[a.game];
                return (
                  <li key={a.game} className="grid grid-cols-[4px_1fr] gap-4 border-b border-line py-3">
                    <span className={gameBg(m.accent)} aria-hidden="true" />
                    <div>
                      <p className={cx("text-sm font-semibold", gameText(m.accent))}>{m.label}</p>
                      <p className="score text-lg">{a.account_name}</p>
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
          <p className="mt-3 text-xs text-dim">Self-reported; not verified by game publishers.</p>
        </section>

        <section aria-labelledby="history-h">
          <h2 id="history-h" className="mb-3 border-b-[3px] border-ink pb-3 text-2xl">Competitive record</h2>
          <p className="text-dim">Tournament history, statistics and achievements will appear here once events and results launch.</p>
        </section>
      </div>
      <Link to="/players" className="mt-14 inline-block text-sm font-semibold text-dim hover:text-ink">All players</Link>
    </article>
  );
}
