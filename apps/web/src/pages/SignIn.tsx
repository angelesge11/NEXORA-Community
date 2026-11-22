import { Navigate, useSearchParams } from "react-router-dom";
import { useAuth } from "../features/auth/AuthProvider";
import { Panel } from "../design/primitives";
import { StatePanel } from "../design/StatePanel";

const ERRORS: Record<string, string> = {
  discord_denied: "You cancelled the Discord sign-in. Nothing was changed.",
  discord_failed: "Discord sign-in didn't complete. Please try again.",
  state_invalid: "Your sign-in session expired or couldn't be verified. Please start again.",
  not_configured: "Discord sign-in isn't set up on this server yet.",
  rate_limited: "Too many sign-in attempts. Please wait a minute and try again.",
};

export default function SignIn() {
  const { status } = useAuth();
  const [params] = useSearchParams();
  const error = params.get("error");

  if (status === "loading") return <StatePanel kind="loading" title="Checking your session" />;
  if (status === "authenticated") return <Navigate to="/account" replace />;

  return (
    <section className="mx-auto grid max-w-shell gap-12 px-5 py-20 lg:grid-cols-[1.2fr_1fr] lg:px-10">
      <div>
        <h1 className="text-4xl sm:text-6xl">Sign in</h1>
        <p className="mt-6 max-w-lg text-lg text-dim">
          Use your Discord account to register for events and manage your player profile. First time here? Your profile is created automatically.
        </p>
      </div>

      <Panel>
        <div className="space-y-5 p-6">
          {error && (
            <p role="alert" className="rounded-xl border-2 border-pink bg-wash px-3 py-2 text-sm">
              {ERRORS[error] ?? "Sign-in failed. Please try again."}
            </p>
          )}
          <a href="/auth/discord/redirect" className="pop inline-flex bg-pri px-6 py-3 font-display text-xl hover:bg-pink">
            Continue with Discord
          </a>
          <ul className="space-y-1.5 text-sm text-dim">
            <li>NEXORA only reads your Discord username, display name, and avatar.</li>
            <li>No email, no password, no access to your servers or messages.</li>
          </ul>
        </div>
      </Panel>
    </section>
  );
}
