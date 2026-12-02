import { Link } from "react-router-dom";
import { useAuth } from "./AuthProvider";
import { Avatar } from "../../design/Avatar";
import { useSakuga } from "../sakuga/SakugaProvider";

export function AuthControls({ onNavigate }: { onNavigate?: () => void }) {
  const { status, me, logout } = useAuth();
  const { toast } = useSakuga();

  if (status === "loading") return <span className="h-9 w-24 animate-pulse bg-wash" aria-label="Loading account" />;

  if (status === "authenticated" && me) {
    return (
      <div className="flex items-center gap-4">
        {me.role === "admin" && <Link to="/admin" onClick={onNavigate} className="text-sm font-semibold text-dim hover:text-ink">Organizer</Link>}
        <Link to="/account" onClick={onNavigate} className="flex items-center gap-2 text-sm font-semibold hover:text-pinkdeep">
          <Avatar name={me.profile.display_name} src={me.profile.avatar_url} size={28} />
          {me.profile.display_name}
        </Link>
        <button onClick={() => { onNavigate?.(); void logout().then(() => toast("Signed out. See you soon!")); }} className="text-sm text-dim hover:text-ink">Sign out</button>
      </div>
    );
  }

  return (
    <Link to="/sign-in" onClick={onNavigate} className="pop bg-pri px-4 py-2 font-display text-base text-ink hover:bg-pink">
      Sign in
    </Link>
  );
}
