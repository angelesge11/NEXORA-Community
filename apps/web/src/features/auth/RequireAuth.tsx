import { Navigate, useLocation } from "react-router-dom";
import type { ReactNode } from "react";
import { useAuth } from "./AuthProvider";
import { StatePanel } from "../../design/StatePanel";

/** Frontend guard for UX only. The API enforces authorization on every account endpoint. */
export default function RequireAuth({ children }: { children: ReactNode }) {
  const { status, error, refresh } = useAuth();
  const location = useLocation();

  if (status === "loading") return <StatePanel kind="loading" title="Checking your session" />;
  if (status === "error")
    return <StatePanel kind="error" title="Couldn't load your account" message={error ?? undefined} onRetry={refresh} />;
  if (status === "unauthenticated")
    return <Navigate to="/sign-in" replace state={{ from: location.pathname }} />;
  return <>{children}</>;
}
