import { useState, type FormEvent } from "react";
import { ApiError } from "../../lib/api";
import { GAME_KEYS, GAME_META, GAME_MODES, type GameKey } from "../../lib/constants";
import { fromLocalInput, localTimeZone, toLocalInput } from "../../lib/time";
import type { AdminEvent } from "../../lib/types";
import { fieldClass, FieldError, labelClass } from "../../design/forms";
import { SakugaButton } from "../sakuga/SakugaButton";

export interface EventPayload {
  title: string;
  description: string | null;
  game: GameKey;
  mode: string;
  starts_at: string;
  registration_opens_at: string;
  registration_closes_at: string;
  check_in_minutes: number;
  capacity: number;
  requires_approval: boolean;
}

interface Values {
  title: string; description: string; game: GameKey; mode: string;
  starts_at: string; registration_opens_at: string; registration_closes_at: string;
  check_in_minutes: string; capacity: string; requires_approval: boolean;
}

/** Sensible starting point for a new event: a week from now at 18:00, registration open now and closing an hour before. */
function defaults(): Values {
  const starts = new Date();
  starts.setDate(starts.getDate() + 7);
  starts.setHours(18, 0, 0, 0);
  const opens = new Date();
  opens.setMinutes(0, 0, 0);
  const closes = new Date(starts.getTime() - 60 * 60 * 1000);
  return {
    title: "", description: "", game: "val", mode: "5v5",
    starts_at: toLocalInput(starts.toISOString()),
    registration_opens_at: toLocalInput(opens.toISOString()),
    registration_closes_at: toLocalInput(closes.toISOString()),
    check_in_minutes: "30", capacity: "16", requires_approval: false,
  };
}

const fromEvent = (e: AdminEvent): Values => ({
  title: e.title, description: e.description ?? "", game: e.game, mode: e.mode,
  starts_at: toLocalInput(e.starts_at),
  registration_opens_at: toLocalInput(e.registration_opens_at),
  registration_closes_at: toLocalInput(e.registration_closes_at),
  check_in_minutes: String(e.check_in_minutes), capacity: String(e.capacity), requires_approval: e.requires_approval,
});

/** Create and edit share this form. Times are typed in the organizer's local zone and sent as UTC. */
export function EventForm({
  initial, locked = false, submitLabel, onSubmit,
}: { initial?: AdminEvent; locked?: boolean; submitLabel: string; onSubmit: (payload: EventPayload) => Promise<void> }) {
  const [v, setV] = useState<Values>(() => (initial ? fromEvent(initial) : defaults()));
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState<{ kind: "ok" | "error"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const set = <K extends keyof Values>(key: K, value: Values[K]) => setV((cur) => ({ ...cur, [key]: value }));

  function changeGame(game: GameKey) {
    setV((cur) => ({ ...cur, game, mode: cur.mode in GAME_MODES[game] ? cur.mode : Object.keys(GAME_MODES[game])[0] }));
  }

  async function submit(e: FormEvent) {
    e.preventDefault();
    setMessage(null);

    const starts = fromLocalInput(v.starts_at), opens = fromLocalInput(v.registration_opens_at), closes = fromLocalInput(v.registration_closes_at);
    const missing: Record<string, string[]> = {};
    if (!starts) missing.starts_at = ["Choose a date and time."];
    if (!opens) missing.registration_opens_at = ["Choose a date and time."];
    if (!closes) missing.registration_closes_at = ["Choose a date and time."];
    if (Object.keys(missing).length) { setErrors(missing); return; }

    setErrors({}); setBusy(true);
    try {
      await onSubmit({
        title: v.title.trim(),
        description: v.description.trim() || null,
        game: v.game, mode: v.mode,
        starts_at: starts, registration_opens_at: opens, registration_closes_at: closes,
        check_in_minutes: Number(v.check_in_minutes), capacity: Number(v.capacity),
        requires_approval: v.requires_approval,
      });
      setMessage({ kind: "ok", text: "Saved." });
    } catch (err) {
      if (err instanceof ApiError) {
        setErrors(err.errors);
        setMessage({ kind: "error", text: err.status === 422 ? "Fix the highlighted fields." : err.message });
      } else {
        setMessage({ kind: "error", text: "Something went wrong." });
      }
    } finally {
      setBusy(false);
    }
  }

  const err = (k: string) => errors[k];
  const bad = (k: string) => !!errors[k];

  return (
    <form onSubmit={submit} noValidate>
      <fieldset disabled={locked || busy} className="grid gap-5 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <label htmlFor="title" className={labelClass}>Title</label>
          <input id="title" className={fieldClass} maxLength={120} value={v.title} aria-invalid={bad("title")} aria-describedby="title-err" onChange={(e) => set("title", e.target.value)} />
          <FieldError id="title-err" msgs={err("title")} />
        </div>

        <div className="sm:col-span-2">
          <label htmlFor="description" className={labelClass}>Description</label>
          <textarea id="description" rows={4} className={fieldClass} maxLength={4000} value={v.description} aria-describedby="description-err" onChange={(e) => set("description", e.target.value)} />
          <FieldError id="description-err" msgs={err("description")} />
        </div>

        <div>
          <label htmlFor="game" className={labelClass}>Game</label>
          <select id="game" className={fieldClass} value={v.game} aria-invalid={bad("game")} aria-describedby="game-err" onChange={(e) => changeGame(e.target.value as GameKey)}>
            {GAME_KEYS.map((g) => <option key={g} value={g}>{GAME_META[g].label}</option>)}
          </select>
          <FieldError id="game-err" msgs={err("game")} />
        </div>

        <div>
          <label htmlFor="mode" className={labelClass}>Mode</label>
          <select id="mode" className={fieldClass} value={v.mode} aria-invalid={bad("mode")} aria-describedby="mode-err" onChange={(e) => set("mode", e.target.value)}>
            {Object.entries(GAME_MODES[v.game]).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
          </select>
          <FieldError id="mode-err" msgs={err("mode")} />
        </div>

        <div>
          <label htmlFor="starts_at" className={labelClass}>Starts</label>
          <input id="starts_at" type="datetime-local" className={fieldClass} value={v.starts_at} aria-invalid={bad("starts_at")} aria-describedby="starts_at-err" onChange={(e) => set("starts_at", e.target.value)} />
          <FieldError id="starts_at-err" msgs={err("starts_at")} />
        </div>

        <div>
          <label htmlFor="check_in_minutes" className={labelClass}>Check-in opens (minutes before start)</label>
          <input id="check_in_minutes" type="number" min={0} max={1440} className={fieldClass} value={v.check_in_minutes} aria-invalid={bad("check_in_minutes")} aria-describedby="check_in_minutes-err" onChange={(e) => set("check_in_minutes", e.target.value)} />
          <FieldError id="check_in_minutes-err" msgs={err("check_in_minutes")} />
        </div>

        <div>
          <label htmlFor="registration_opens_at" className={labelClass}>Registration opens</label>
          <input id="registration_opens_at" type="datetime-local" className={fieldClass} value={v.registration_opens_at} aria-invalid={bad("registration_opens_at")} aria-describedby="registration_opens_at-err" onChange={(e) => set("registration_opens_at", e.target.value)} />
          <FieldError id="registration_opens_at-err" msgs={err("registration_opens_at")} />
        </div>

        <div>
          <label htmlFor="registration_closes_at" className={labelClass}>Registration closes</label>
          <input id="registration_closes_at" type="datetime-local" className={fieldClass} value={v.registration_closes_at} aria-invalid={bad("registration_closes_at")} aria-describedby="registration_closes_at-err" onChange={(e) => set("registration_closes_at", e.target.value)} />
          <FieldError id="registration_closes_at-err" msgs={err("registration_closes_at")} />
        </div>

        <div>
          <label htmlFor="capacity" className={labelClass}>Capacity (players)</label>
          <input id="capacity" type="number" min={1} max={1000} className={fieldClass} value={v.capacity} aria-invalid={bad("capacity")} aria-describedby="capacity-err" onChange={(e) => set("capacity", e.target.value)} />
          <FieldError id="capacity-err" msgs={err("capacity")} />
        </div>

        <div className="flex items-end pb-2">
          <label className="flex items-center gap-3 font-semibold">
            <input type="checkbox" className="h-5 w-5 accent-[#8F8DF7]" checked={v.requires_approval} onChange={(e) => set("requires_approval", e.target.checked)} />
            Organizers approve each entry
          </label>
        </div>
      </fieldset>

      <p className="mt-3 text-xs text-dim">Times are in your time zone ({localTimeZone()}) and shown to players in theirs.</p>

      <div className="mt-6 flex flex-wrap items-center gap-4">
        {!locked && <SakugaButton type="submit" disabled={busy}>{busy ? "Saving…" : submitLabel}</SakugaButton>}
        {locked && <p className="text-sm text-dim">Finished and cancelled events can't be edited.</p>}
        {message?.kind === "ok" && <span role="status" className="text-sm text-gold">{message.text}</span>}
        {message?.kind === "error" && <span role="alert" className="text-sm text-pinkdeep">{message.text}</span>}
      </div>
    </form>
  );
}
