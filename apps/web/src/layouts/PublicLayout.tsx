import { useEffect, useState } from "react";
import { Link, NavLink, Outlet, useLocation } from "react-router-dom";
import { AnimatePresence, motion } from "framer-motion";
import { Menu, X, Radio } from "lucide-react";
import { Logo } from "../design/Logo";
import { cx } from "../design/primitives";
import { AuthControls } from "../features/auth/AuthControls";
import { SakugaProvider } from "../features/sakuga/SakugaProvider";

const links = [
  { to: "/events", label: "Events" },
  { to: "/live", label: "Live" },
  { to: "/players", label: "Players" },
  { to: "/teams", label: "Teams" },
  { to: "/leaderboards", label: "Leaderboards" },
  { to: "/hall-of-fame", label: "Hall of Fame" },
];

export default function PublicLayout() {
  const [open, setOpen] = useState(false);
  const { pathname } = useLocation();
  useEffect(() => setOpen(false), [pathname]);

  return (
    <SakugaProvider>
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:bg-pri focus:px-3 focus:py-2 focus:text-ink">
        Skip to content
      </a>
      <header className="sticky top-0 z-40 border-b-[3px] border-ink bg-paper/95 backdrop-blur-sm">
        <div className="mx-auto flex h-16 max-w-shell items-center justify-between px-5 lg:px-10">
          <Link to="/" className="shrink-0"><Logo /></Link>

          <nav aria-label="Primary" className="hidden items-center gap-1 lg:flex">
            {links.map((l) => (
              <NavLink
                key={l.to}
                to={l.to}
                className={({ isActive }) =>
                  cx("relative px-4 py-2 text-sm font-semibold transition-colors", isActive ? "text-ink" : "text-dim hover:text-ink")
                }
              >
                {({ isActive }) => (
                  <>
                    {l.label}
                    {isActive && <span className="absolute inset-x-3 -bottom-[17px] h-1.5 rounded-t-full bg-pink" />}
                  </>
                )}
              </NavLink>
            ))}
          </nav>

          <div className="hidden items-center gap-4 lg:flex">
            <Link to="/live" className="flex items-center gap-1.5 text-sm text-dim hover:text-ink">
              <Radio size={15} className="text-pinkdeep" /> Match Center
            </Link>
            <AuthControls />
          </div>

          <button
            className="p-2 lg:hidden"
            aria-label={open ? "Close menu" : "Open menu"}
            aria-expanded={open}
            aria-controls="mobile-nav"
            onClick={() => setOpen((v) => !v)}
          >
            {open ? <X /> : <Menu />}
          </button>
        </div>

        <AnimatePresence>
          {open && (
            <motion.nav
              id="mobile-nav"
              aria-label="Mobile"
              initial={{ height: 0, opacity: 0 }}
              animate={{ height: "auto", opacity: 1 }}
              exit={{ height: 0, opacity: 0 }}
              className="overflow-hidden border-t border-line bg-paper lg:hidden"
            >
              <ul className="px-5 py-3">
                {links.map((l) => (
                  <li key={l.to} className="border-b border-line/60 last:border-0">
                    <NavLink to={l.to} className="block py-3 font-display text-2xl">{l.label}</NavLink>
                  </li>
                ))}
                <li className="py-4">
                  <AuthControls onNavigate={() => setOpen(false)} />
                </li>
              </ul>
            </motion.nav>
          )}
        </AnimatePresence>
      </header>

      <main id="main" className="flex-1"><Outlet /></main>

      <footer className="mt-24 border-t border-line">
        <div className="mx-auto grid max-w-shell gap-10 px-5 py-14 lg:grid-cols-[1.4fr_1fr_1fr] lg:px-10">
          <div>
            <Logo />
            <p className="mt-4 font-display text-2xl leading-tight">Play Together.<br />Rise Together.</p>
          </div>
          <div>
            <h3 className="mb-3 text-lg font-bold">Compete</h3>
            <ul className="space-y-2 text-sm text-dim">
              <li><Link className="hover:text-ink" to="/events">Events</Link></li>
              <li><Link className="hover:text-ink" to="/live">Live Match Center</Link></li>
              <li><Link className="hover:text-ink" to="/leaderboards">Leaderboards</Link></li>
            </ul>
          </div>
          <div>
            <h3 className="mb-3 text-lg font-bold">Community</h3>
            <ul className="space-y-2 text-sm text-dim">
              <li><Link className="hover:text-ink" to="/players">Players</Link></li>
              <li><Link className="hover:text-ink" to="/teams">Teams</Link></li>
              <li><Link className="hover:text-ink" to="/hall-of-fame">Hall of Fame</Link></li>
            </ul>
          </div>
        </div>
        <div className="border-t border-line px-5 py-5 text-center text-xs text-dim lg:px-10">
          NEXORA is an independent community platform and is not affiliated with Riot Games, Valve, or Ubisoft.
        </div>
      </footer>
    </div>
    </SakugaProvider>
  );
}
