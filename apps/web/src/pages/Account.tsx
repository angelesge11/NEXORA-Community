import { useEffect, useRef, useState, type FormEvent } from "react";
import { useSearchParams } from "react-router-dom";
import { Link } from "react-router-dom";
import { api, ApiError } from "../lib/api";
import { GAME_KEYS, GAME_META, REGIONS, type GameKey } from "../lib/constants";
import { REGISTRATION_STATUS_LABEL } from "../lib/constants";
import { formatWhen } from "../lib/time";
import type { Me, Registration } from "../lib/types";
import { useApiData } from "../lib/useApiData";
import { useAuth } from "../features/auth/AuthProvider";
import { Avatar } from "../design/Avatar";
import { cx, gameBg } from "../design/primitives";
import { SakugaButton, type SakugaButtonHandle } from "../features/sakuga/SakugaButton";
import { useSakuga } from "../features/sakuga/SakugaProvider";
import { SakugaTooltip } from "../features/sakuga/SakugaTooltip";

const field = "mt-1 w-full rounded-xl border-2 border-ink bg-card px-3 py-2.5 text-ink placeholder:text-dim/60 focus:shadow-[3px_4px_0_#B8B3FF]";
const label = "text-sm font-semibold text-dim";

function FieldError({ id, msgs }: { id: string; msgs?: string[] }) {
  return msgs?.length ? <p id={id} className="mt-1 text-sm text-pinkdeep">{msgs[0]}</p> : null;
}

export default function Account() {
  const { me, setMe } = useAuth();
  const [params] = useSearchParams();
  const { ready, toast } = useSakuga();
  const welcomed = useRef(false);
  const welcome = !!params.get("welcome");
  useEffect(() => {
    if (welcome && ready && !welcomed.current) { welcomed.current = true; toast("Welcome to NEXORA!"); }
  }, [welcome, ready, toast]);
  if (!me) return null;

  return (
    <div className="mx-auto max-w-shell px-5 py-14 lg:px-10">
      <header className="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-6">
        <div className="flex items-center gap-4">
          <Avatar name={me.profile.display_name} src={me.profile.avatar_url} size={64} />
          <div>
            <h1 className="text-3xl leading-none sm:text-4xl">Your profile</h1>
            <p className="mt-1 text-sm text-dim">Signed in as {me.discord_username} on Discord</p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-5">
          {me.role === "admin" && (
            <Link to="/admin" className="font-semibold text-ink underline decoration-pink underline-offset-4 hover:text-pinkdeep">Organizer tools</Link>
          )}
          <Link to={`/players/${me.profile.username}`} className="font-semibold text-ink underline decoration-pink underline-offset-4 hover:text-pinkdeep">
            View public profile
          </Link>
        </div>
      </header>

      {params.get("welcome") && (
        <p role="status" className="mt-6 border-l-2 border-gold bg-card px-4 py-3">
          Welcome to NEXORA. We created your profile from your Discord details. Adjust anything below.
        </p>
      )}

      <div className="mt-10 grid gap-14 lg:grid-cols-2">
        <ProfileForm me={me} onSaved={setMe} />
        <GameAccounts me={me} onSaved={setMe} />
      </div>

      <MyEvents />
    </div>
  );
}

function MyEvents() {
  const regs = useApiData<{ data: Registration[] }>("/api/me/registrations");

  return (
    <section className="mt-14" aria-labelledby="myevents-h">
      <h2 id="myevents-h" className="mb-3 border-b-[3px] border-ink pb-3 text-2xl">Your events</h2>
      {regs.initialLoading && <p className="text-dim">Loading your events…</p>}
      {regs.status === "error" && !regs.data && (
        <p role="alert" className="text-pinkdeep">
          Couldn't load your events. <button onClick={regs.reload} className="font-semibold underline underline-offset-4">Try again</button>
        </p>
      )}
      {regs.data && regs.data.data.length === 0 && (
        <p className="text-dim">
          You haven't registered for anything yet.{" "}
          <Link to="/events" className="font-semibold text-ink underline decoration-pink underline-offset-4">Browse events</Link>
        </p>
      )}
      <ul>
        {regs.data?.data.filter((r) => r.event).map((r) => (
          <li key={r.event!.slug} className="border-b border-line">
            <Link to={`/events/${r.event!.slug}`} className="grid grid-cols-[1fr_auto] items-center gap-4 py-3 hover:bg-wash md:px-2">
              <span className="min-w-0">
                <span className="block truncate font-display text-xl leading-tight">{r.event!.title}</span>
                <span className="score text-xs text-dim">{r.event!.game_label} · {formatWhen(r.event!.starts_at)}</span>
              </span>
              <span className="text-right text-sm font-semibold">
                {REGISTRATION_STATUS_LABEL[r.status] ?? r.status}
                {r.waitlist_position ? ` #${r.waitlist_position}` : ""}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

function ProfileForm({ me, onSaved }: { me: Me; onSaved: (m: Me) => void }) {
  const p = me.profile;
  const [form, setForm] = useState({ display_name: p.display_name, username: p.username, bio: p.bio ?? "", region: p.region ?? "" });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [state, setState] = useState<"idle" | "saving" | "saved" | "failed">("idle");
  const [message, setMessage] = useState("");
  const saveBtn = useRef<SakugaButtonHandle>(null);
  const { toast } = useSakuga();

  async function submit(e: FormEvent) {
    e.preventDefault();
    setState("saving"); setErrors({}); setMessage("");
    try {
      const next = await api<Me>("/api/me/profile", {
        method: "PATCH",
        body: { ...form, bio: form.bio || null, region: form.region || null },
      });
      onSaved(next);
      setState("saved");
      saveBtn.current?.done();
      toast("Profile saved!");
    } catch (err) {
      setState("failed");
      if (err instanceof ApiError) { setErrors(err.errors); setMessage(err.status === 422 ? "Fix the highlighted fields." : err.message); }
      else setMessage("Something went wrong.");
    }
  }

  return (
    <form onSubmit={submit} noValidate aria-labelledby="profile-h">
      <h2 id="profile-h" className="mb-5 text-2xl">Profile</h2>
      <div className="space-y-5">
        <div>
          <label htmlFor="display_name" className={label}>Display name</label>
          <input id="display_name" className={field} maxLength={40} value={form.display_name} aria-invalid={!!errors.display_name} aria-describedby="display_name-err"
            onChange={(e) => setForm({ ...form, display_name: e.target.value })} />
          <FieldError id="display_name-err" msgs={errors.display_name} />
        </div>
        <div>
          <label htmlFor="username" className={label}>Username</label>
          <input id="username" className={cx(field, "score")} maxLength={24} value={form.username} aria-invalid={!!errors.username} aria-describedby="username-err"
            onChange={(e) => setForm({ ...form, username: e.target.value })} />
          <p className="mt-1 text-xs text-dim">Lowercase letters, numbers and underscores. Your profile address is /players/{form.username || "username"}.</p>
          <FieldError id="username-err" msgs={errors.username} />
        </div>
        <div>
          <label htmlFor="bio" className={label}>Bio</label>
          <textarea id="bio" rows={3} className={field} maxLength={280} value={form.bio} aria-describedby="bio-err"
            onChange={(e) => setForm({ ...form, bio: e.target.value })} />
          <p className="mt-1 text-xs text-dim">{form.bio.length}/280</p>
          <FieldError id="bio-err" msgs={errors.bio} />
        </div>
        <div>
          <label htmlFor="region" className={label}>Region</label>
          <select id="region" className={field} value={form.region} onChange={(e) => setForm({ ...form, region: e.target.value })}>
            <option value="">Not set</option>
            {REGIONS.map((r) => <option key={r} value={r}>{r}</option>)}
          </select>
          <FieldError id="region-err" msgs={errors.region} />
        </div>
        <p className="text-xs text-dim">Your avatar is synced from Discord each time you sign in.</p>
      </div>
      <div className="mt-6 flex items-center gap-4">
        <SakugaButton ref={saveBtn} type="submit" disabled={state === "saving"}>{state === "saving" ? "Saving…" : "Save profile"}</SakugaButton>
        {state === "saved" && <span role="status" className="text-sm text-gold">Profile saved.</span>}
        {state === "failed" && <span role="alert" className="text-sm text-pinkdeep">{message}</span>}
      </div>
    </form>
  );
}

function GameAccounts({ me, onSaved }: { me: Me; onSaved: (m: Me) => void }) {
  return (
    <section aria-labelledby="games-h">
      <h2 id="games-h" className="flex items-center gap-3 text-2xl">Game accounts <SakugaTooltip text="Linked accounts show on your public profile." label="About game accounts" /></h2>
      <p className="mb-5 mt-2 text-sm text-dim">Shown on your public profile. These are self-reported and not verified by the game publishers.</p>
      <ul className="border-t border-line">
        {GAME_KEYS.map((g) => (
          <GameRow key={g} game={g} me={me} onSaved={onSaved} />
        ))}
      </ul>
    </section>
  );
}

function GameRow({ game, me, onSaved }: { game: GameKey; me: Me; onSaved: (m: Me) => void }) {
  const meta = GAME_META[game];
  const existing = me.profile.game_accounts.find((a) => a.game === game);
  const [value, setValue] = useState(existing?.account_name ?? "");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const btn = useRef<SakugaButtonHandle>(null);
  const dirty = value.trim() !== (existing?.account_name ?? "");

  async function save(e: FormEvent) {
    e.preventDefault();
    setBusy(true); setErr(null);
    try { onSaved(await api<Me>(`/api/me/game-accounts/${game}`, { method: "PUT", body: { account_name: value.trim() } })); btn.current?.done(); }
    catch (x) { setErr(x instanceof ApiError ? x.errors.account_name?.[0] ?? x.message : "Something went wrong."); }
    finally { setBusy(false); }
  }

  async function remove() {
    setBusy(true); setErr(null);
    try { onSaved(await api<Me>(`/api/me/game-accounts/${game}`, { method: "DELETE" })); setValue(""); }
    catch (x) { setErr(x instanceof ApiError ? x.message : "Something went wrong."); }
    finally { setBusy(false); }
  }

  return (
    <li className="grid grid-cols-[4px_1fr] gap-4 border-b border-line py-4">
      <span className={gameBg(meta.accent)} aria-hidden="true" />
      <form onSubmit={save}>
        <label htmlFor={`ga-${game}`} className="font-display text-xl">{meta.label}</label>
        <div className="mt-2 flex flex-wrap gap-2">
          <input id={`ga-${game}`} aria-label={`${meta.label} ${meta.idLabel}`} className={cx(field, "mt-0 min-w-0 flex-1")} placeholder={`${meta.idLabel}: ${meta.placeholder}`}
            value={value} maxLength={64} onChange={(e) => setValue(e.target.value)} aria-invalid={!!err} />
          <SakugaButton ref={btn} type="submit" variant="secondary" disabled={busy || !dirty || value.trim().length < 2}>{existing ? "Update" : "Link"}</SakugaButton>
          {existing && <button type="button" onClick={remove} disabled={busy} className="px-2 text-sm text-dim hover:text-ink">Remove</button>}
        </div>
        {err && <p role="alert" className="mt-1 text-sm text-pinkdeep">{err}</p>}
      </form>
    </li>
  );
}
