import { forwardRef, useImperativeHandle, useRef, type ReactNode } from "react";
import { useSakuga } from "./SakugaProvider";
import { cx } from "../../design/primitives";

export interface SakugaButtonHandle { /** Lands the check mark; call only when the action worked. */ done: (ms?: number) => void }

interface Props {
  variant?: "primary" | "secondary";
  type?: "button" | "submit";
  disabled?: boolean;
  onClick?: () => void;
  className?: string;
  children: ReactNode;
}

const fallback =
  "pop inline-flex items-center px-5 py-2.5 font-display text-lg transition-colors disabled:opacity-45 motion-safe:transition-all motion-safe:active:translate-x-[3px] motion-safe:active:translate-y-[4px] motion-safe:active:shadow-none";

/**
 * Anime impact-frame button when the effects are loaded; otherwise a plain native button with the
 * same look. The native fallback is also what overlays, admin screens, reduced-motion users and
 * tests get, so behaviour never depends on the effects loading.
 */
export const SakugaButton = forwardRef<SakugaButtonHandle, Props>(function SakugaButton(
  { variant = "primary", type = "button", disabled = false, onClick, className, children }, ref,
) {
  const { ready } = useSakuga();
  const el = useRef<HTMLElement & { done?: (ms?: number) => void }>(null);
  useImperativeHandle(ref, () => ({ done: (ms) => el.current?.done?.(ms) }), []);

  if (!ready) {
    return (
      <button type={type} disabled={disabled} onClick={onClick}
        className={cx(fallback, variant === "primary" ? "bg-pri hover:bg-pink" : "bg-card hover:bg-wash", className)}>
        {children}
      </button>
    );
  }

  // React 18 stringifies custom-element props, so a `disabled={false}` would still disable the button.
  return (
    <sakuga-button ref={el} variant={variant === "secondary" ? "secondary" : undefined} type={type === "submit" ? "submit" : undefined}
      {...(disabled ? { disabled: "" as const } : {})}
      onClick={() => { if (!disabled) onClick?.(); }}>
      {children}
    </sakuga-button>
  );
});
