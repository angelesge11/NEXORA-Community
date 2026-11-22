import { useSakuga } from "./SakugaProvider";

/** Decorative extra hint. Renders nothing unless effects are loaded, so it must never carry essential info. */
export function SakugaTooltip({ text, label }: { text: string; label: string }) {
  const { ready } = useSakuga();
  return ready ? <sakuga-tooltip text={text} label={label} /> : null;
}
