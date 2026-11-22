import type { ComponentPropsWithoutRef, ReactNode } from "react";
import { Link, type LinkProps } from "react-router-dom";

export function cx(...parts: Array<string | false | null | undefined>) {
  return parts.filter(Boolean).join(" ");
}

/** Sticker-style panel: thick ink outline with a hard lavender offset shadow. */
export function Panel({
  children, className, inner, tone = "card",
}: { children: ReactNode; className?: string; inner?: string; tone?: "card" | "wash" }) {
  return (
    <div className={cx("rounded-[15px] border-[3px] border-ink shadow-[6px_7px_0_#B8B3FF]", tone === "card" ? "bg-card" : "bg-wash", className)}>
      <div className={cx("h-full", inner)}>{children}</div>
    </div>
  );
}

const btnBase =
  "pop inline-flex items-center gap-2 px-5 py-3 font-display text-lg transition-colors motion-safe:transition-all motion-safe:active:translate-x-[3px] motion-safe:active:translate-y-[4px] motion-safe:active:shadow-none";
const variants = {
  primary: "bg-pri text-ink hover:bg-pink",
  ghost: "bg-card text-ink hover:bg-wash",
};

export function ButtonLink({
  variant = "primary", className, ...props
}: LinkProps & { variant?: keyof typeof variants }) {
  return <Link {...props} className={cx(btnBase, variants[variant], className)} />;
}

export function AnchorButton({
  variant = "ghost", className, ...props
}: ComponentPropsWithoutRef<"a"> & { variant?: keyof typeof variants }) {
  return <a {...props} className={cx(btnBase, variants[variant], className)} />;
}

const accentBg: Record<string, string> = {
  lol: "bg-game-lol", tft: "bg-game-tft", val: "bg-game-val", cs2: "bg-game-cs2", r6: "bg-game-r6",
};
const accentText: Record<string, string> = {
  lol: "text-game-lol", tft: "text-game-tft", val: "text-game-val", cs2: "text-game-cs2", r6: "text-game-r6",
};
export const gameBg = (a: string) => accentBg[a] ?? "bg-dim";
export const gameText = (a: string) => accentText[a] ?? "text-dim";

export function SampleMark() {
  return (
    <span className="pop border-2 bg-wash px-2 py-0.5 text-xs font-bold text-dim shadow-none" title="Placeholder content until the API exists">
      Sample data
    </span>
  );
}

export function SectionHeader({
  title, aside, id,
}: { title: string; aside?: ReactNode; id?: string }) {
  return (
    <div className="mb-8 flex flex-wrap items-end justify-between gap-4 border-b-[3px] border-ink pb-4">
      <h2 id={id} className="text-3xl leading-none sm:text-4xl">{title}</h2>
      {aside}
    </div>
  );
}
