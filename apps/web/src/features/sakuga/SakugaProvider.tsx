import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from "react";

/**
 * Loads the vendored Sakuga VFX components (plain scripts that register custom elements) on demand.
 *
 * SCOPE: mount this only inside layouts where effects are wanted (PublicLayout). OBS overlay routes
 * and future admin screens use other layouts, so these scripts are never even downloaded there.
 * With prefers-reduced-motion, nothing loads and every control falls back to a native element.
 */

const COMPONENTS = [
  ["sakuga-button", "button.js"],
  ["sakuga-toast", "toast.js"],
  ["sakuga-tooltip", "tooltip.js"],
] as const;

interface Value { ready: boolean; toast: (message: string) => void }
const SakugaContext = createContext<Value>({ ready: false, toast: () => {} });
export const useSakuga = () => useContext(SakugaContext);

interface ToastEl extends HTMLElement { show?: (message?: string) => void }

function load(tag: string, file: string): Promise<unknown> {
  if (!customElements.get(tag) && !document.querySelector(`script[data-sakuga="${tag}"]`)) {
    const s = document.createElement("script"); // classic script on purpose: not a module
    s.src = `/sakuga-vfx/${file}`;
    s.async = true;
    s.dataset.sakuga = tag;
    document.head.appendChild(s);
  }
  return customElements.whenDefined(tag);
}

export function SakugaProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const toastRef = useRef<ToastEl | null>(null);
  const timer = useRef<number>();

  useEffect(() => {
    if (window.matchMedia?.("(prefers-reduced-motion: reduce)").matches) return;
    let cancelled = false;
    void Promise.all(COMPONENTS.map(([tag, file]) => load(tag, file))).then(() => { if (!cancelled) setReady(true); });
    return () => { cancelled = true; window.clearTimeout(timer.current); };
  }, []);

  const toast = useCallback((message: string) => {
    const el = toastRef.current;
    if (!el?.show) return;
    // The hidden toast still occupies its box; only let it take clicks while it is showing.
    el.style.pointerEvents = "auto";
    el.show(message);
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(() => { el.style.pointerEvents = "none"; }, 3600);
  }, []);

  const value = useMemo(() => ({ ready, toast }), [ready, toast]);

  return (
    <SakugaContext.Provider value={value}>
      {children}
      {ready && <sakuga-toast ref={toastRef} style={{ position: "fixed", left: 16, bottom: 16, zIndex: 60, pointerEvents: "none" }} />}
    </SakugaContext.Provider>
  );
}
