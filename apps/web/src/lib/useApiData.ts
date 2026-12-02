import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "./api";

interface State<T> { status: "idle" | "loading" | "ready" | "error"; data?: T; error?: ApiError }

/**
 * GET a path and track loading / error / data. Pass `null` to skip (for example while signed out).
 * Previous data is kept while reloading, so a refresh after an action never blanks the screen.
 */
export function useApiData<T>(path: string | null) {
  const [state, setState] = useState<State<T>>({ status: path === null ? "idle" : "loading" });
  const [nonce, setNonce] = useState(0);

  useEffect(() => {
    if (path === null) { setState({ status: "idle" }); return; }
    let cancelled = false;
    setState((s) => ({ status: "loading", data: s.data }));
    api<T>(path)
      .then((data) => { if (!cancelled) setState({ status: "ready", data }); })
      .catch((e: unknown) => {
        if (!cancelled) setState({ status: "error", error: e instanceof ApiError ? e : new ApiError(0, "Something went wrong.") });
      });
    return () => { cancelled = true; };
  }, [path, nonce]);

  const reload = useCallback(() => setNonce((n) => n + 1), []);
  // "idle" with a real path is the single render before the effect starts the request (for example the moment a
  // session resolves and `path` flips from null to a URL). Treat it as loading so screens never flash a wrong state.
  const initialLoading = path !== null && state.data === undefined && (state.status === "loading" || state.status === "idle");
  return { ...state, reload, initialLoading };
}
