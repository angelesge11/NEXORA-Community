import { createBrowserRouter } from "react-router-dom";
import PublicLayout from "../layouts/PublicLayout";
import OverlayLayout from "../layouts/OverlayLayout";
import Home from "../pages/Home";
import Placeholder from "../pages/Placeholder";
import Overlay from "../overlays/Overlay";
import SignIn from "../pages/SignIn";
import Account from "../pages/Account";
import Players from "../pages/Players";
import PlayerProfilePage from "../pages/PlayerProfilePage";
import RequireAuth from "../features/auth/RequireAuth";

const stub = (title: string, milestone: string, note: string) => (
  <Placeholder title={title} milestone={milestone} note={note} />
);

export const router = createBrowserRouter([
  {
    element: <PublicLayout />,
    children: [
      { path: "/", element: <Home /> },
      { path: "/events", element: stub("Events", "Milestone 03", "Upcoming, ongoing, and completed events with game filters and registration status.") },
      { path: "/live", element: stub("Live Match Center", "Milestone 07", "Current matches, standings, and brackets updating in real time.") },
      { path: "/players", element: <Players /> },
      { path: "/players/:username", element: <PlayerProfilePage /> },
      { path: "/account", element: <RequireAuth><Account /></RequireAuth> },
      { path: "/teams", element: stub("Teams", "Milestone 02 to 03", "Team profiles, members, and tournament history.") },
      { path: "/leaderboards", element: stub("Leaderboards", "Milestone 08", "Rankings per game, for players and teams.") },
      { path: "/hall-of-fame", element: stub("Hall of Fame", "Milestone 08", "Champions and landmark moments from past competitions.") },
      { path: "/sign-in", element: <SignIn /> },
      { path: "*", element: stub("Page not found", "n/a", "That address doesn't exist. Use the navigation to find what you need.") },
    ],
  },
  {
    element: <OverlayLayout />,
    children: [{ path: "/overlay/:game", element: <Overlay /> }],
  },
]);
