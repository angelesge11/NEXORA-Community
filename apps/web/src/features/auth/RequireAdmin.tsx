import { Navigate, useLocation } from "react-router-dom";
import type { ReactNode } from "react";
import { useAuth } from "./AuthProvider";
import { StatePanel } from "../../design/StatePanel";

/** UX guard only: the API checks the administrator role in the database on every /api/admin request. */
export default function RequireAdmin({ children }: { children: ReactNode }) {
  const { status, me, error, refresh } = useAuth();
  const location = useLocation();

  if (status === "loading") return <StatePanel kind="loading" title="Checking your session" />;
  if (status === "error") return <StatePanel kind="error" title="Couldn't load your account" message={error ?? undefined} onRetry={refresh} />;
  if (status === "unauthenticated") return <Navigate to="/sign-in" replace state={{ from: location.pathname }} />;
  if (me?.role !== "admin") return <StatePanel kind="empty" title="Organizers only" message="Your account doesn't have access to this area." />;
  return <>{children}</>;
}
