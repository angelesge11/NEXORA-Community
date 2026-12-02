import { Link, NavLink, Outlet } from "react-router-dom";
import { Logo } from "../design/Logo";
import { AuthControls } from "../features/auth/AuthControls";
import { cx } from "../design/primitives";

/**
 * Organizer shell. It deliberately does NOT include SakugaProvider: operational screens stay plain and fast,
 * and the animation scripts are never downloaded here (see docs/DESIGN.md).
 */
export default function AdminLayout() {
  const link = ({ isActive }: { isActive: boolean }) =>
    cx("px-3 py-2 text-sm font-semibold transition-colors", isActive ? "text-ink underline decoration-pink decoration-4 underline-offset-8" : "text-dim hover:text-ink");

  return (
    <div className="flex min-h-screen flex-col">
      <header className="border-b-[3px] border-ink bg-paper">
        <div className="mx-auto flex min-h-16 max-w-shell flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-2 lg:px-10">
          <div className="flex flex-wrap items-center gap-x-6 gap-y-1">
            <Link to="/admin"><Logo /></Link>
            <span className="pop border-2 bg-pri px-2 py-0.5 text-xs font-bold shadow-none">Organizer</span>
            <nav aria-label="Organizer" className="flex">
              <NavLink to="/admin" end className={link}>Events</NavLink>
              <NavLink to="/admin/audit" className={link}>Audit log</NavLink>
            </nav>
          </div>
          <div className="flex items-center gap-5">
            <Link to="/" className="text-sm text-dim hover:text-ink">View site</Link>
            <AuthControls />
          </div>
        </div>
      </header>
      <main id="main" className="flex-1"><Outlet /></main>
    </div>
  );
}
