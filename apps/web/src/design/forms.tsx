export const fieldClass = "mt-1 w-full rounded-xl border-2 border-ink bg-card px-3 py-2.5 text-ink placeholder:text-dim/60 focus:shadow-[3px_4px_0_#B8B3FF] disabled:opacity-60";
export const labelClass = "text-sm font-semibold text-dim";
/** Compact button for table rows and toolbars. */
export const smallButton = "pop border-2 bg-card px-3 py-1 text-sm font-semibold shadow-none hover:bg-wash disabled:opacity-40";

export function FieldError({ id, msgs }: { id: string; msgs?: string[] }) {
  return msgs?.length ? <p id={id} className="mt-1 text-sm text-pinkdeep">{msgs[0]}</p> : null;
}
