import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import { api, ApiError } from "../../lib/api";
import type { Me } from "../../lib/types";

type Status = "loading" | "authenticated" | "unauthenticated" | "error";

interface AuthValue {
  status: Status;
  me: Me | null;
  error: string | null;
  refresh: () => Promise<void>;
  setMe: (me: Me) => void;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>("loading");
  const [me, setMeState] = useState<Me | null>(null);
  const [error, setError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    setStatus("loading");
    try {
      setMeState(await api<Me>("/api/me"));
      setError(null);
      setStatus("authenticated");
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) {
        setMeState(null);
        setStatus("unauthenticated");
      } else {
        setError(e instanceof ApiError ? e.message : "Something went wrong.");
        setStatus("error");
      }
    }
  }, []);

  useEffect(() => { void refresh(); }, [refresh]);

  const setMe = useCallback((next: Me) => { setMeState(next); setStatus("authenticated"); }, []);

  const logout = useCallback(async () => {
    try { await api<void>("/api/auth/logout", { method: "POST" }); } finally {
      setMeState(null);
      setStatus("unauthenticated");
    }
  }, []);

  const value = useMemo(() => ({ status, me, error, refresh, setMe, logout }), [status, me, error, refresh, setMe, logout]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside <AuthProvider>");
  return ctx;
}
