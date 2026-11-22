// Post-deploy smoke test of the Vercel -> Render -> Neon chain, from the browser's point of view.
// Usage:  node scripts/verify-deployment.mjs https://your-app.vercel.app
// It performs only harmless requests. It cannot complete a real Discord login: that stays a manual check.
const base = (process.argv[2] ?? "").replace(/\/$/, "");
if (!/^https?:\/\//.test(base)) { console.error("Usage: node scripts/verify-deployment.mjs <https://public-url>"); process.exit(2); }
const secure = base.startsWith("https://");
const results = [];
const check = (name, ok, detail = "") => results.push({ name, ok, detail });
const get = (path, init = {}) => fetch(base + path, { redirect: "manual", ...init });
const cookies = (res) => res.headers.getSetCookie?.() ?? [];

try {
  // 1. API reachable through the proxy, JSON, not cacheable, hardened.
  let r = await get("/api/health", { headers: { Accept: "application/json" } });
  check("GET /api/health returns 200 JSON through the proxy", r.status === 200 && (await r.json().catch(() => ({}))).status === "ok", `status ${r.status}`);
  check("API responses are no-store", /no-store/i.test(r.headers.get("cache-control") ?? ""), r.headers.get("cache-control") ?? "missing");
  check("API sets X-Content-Type-Options: nosniff", r.headers.get("x-content-type-options") === "nosniff");

  // 2. Unauthenticated access is a JSON 401, not a redirect or HTML.
  r = await get("/api/me", { headers: { Accept: "application/json" } });
  check("GET /api/me while signed out is JSON 401", r.status === 401 && (r.headers.get("content-type") ?? "").includes("json"), `status ${r.status}`);

  // 3. Public data works and exposes no private fields.
  r = await get("/api/players", { headers: { Accept: "application/json" } });
  const body = await r.text();
  check("GET /api/players is 200 and leaks no private fields", r.status === 200 && !/discord_id|"role"|remember_token/.test(body), `status ${r.status}`);

  // 4. CSRF cookie flow: cookies must be first-party to this origin and correctly flagged.
  r = await get("/sanctum/csrf-cookie", { headers: { Accept: "application/json" } });
  const set = cookies(r);
  const xsrf = set.find((c) => /^XSRF-TOKEN=/i.test(c));
  const session = set.find((c) => /session/i.test(c.split("=")[0]));
  check("/sanctum/csrf-cookie returns 204 through the proxy", r.status === 204, `status ${r.status}`);
  check("XSRF-TOKEN cookie is set and readable by JS (not HttpOnly)", !!xsrf && !/httponly/i.test(xsrf));
  check("Session cookie is set", !!session);
  if (session) {
    check("Session cookie is HttpOnly", /httponly/i.test(session));
    check("Session cookie is Secure (required on https)", !secure || /;\s*secure/i.test(session));
    check("Session cookie has SameSite=Lax or Strict", /samesite=(lax|strict)/i.test(session));
    check("Session cookie is host-only (no Domain attribute)", !/;\s*domain=/i.test(session), "a Domain attribute would widen the cookie's scope");
  }

  // 5. OAuth start: redirect to Discord with the PUBLIC callback URL, a state, and no secret.
  r = await get("/auth/discord/redirect");
  const loc = r.headers.get("location") ?? "";
  let u; try { u = new URL(loc); } catch { u = null; }
  check("OAuth start redirects (302) to discord.com", r.status === 302 && u?.host === "discord.com", `status ${r.status} -> ${loc.slice(0, 60)}`);
  if (u?.host === "discord.com") {
    check("redirect_uri is the public callback URL on this origin", u.searchParams.get("redirect_uri") === `${base}/auth/discord/callback`, u.searchParams.get("redirect_uri") ?? "missing");
    check("OAuth scope is identify only", u.searchParams.get("scope") === "identify", u.searchParams.get("scope") ?? "missing");
    check("OAuth state is present and long", (u.searchParams.get("state") ?? "").length >= 32);
    check("No client secret in the redirect", !/secret/i.test(loc));
  }
  check("OAuth start is no-store", /no-store/i.test(r.headers.get("cache-control") ?? ""));
  check("OAuth start set the session cookie (needed to verify state on callback)", cookies(r).some((c) => /session/i.test(c.split("=")[0])));

  // 6. Writes without a session/CSRF token are refused.
  r = await get("/api/auth/logout", { method: "POST", headers: { Accept: "application/json" } });
  check("POST /api/auth/logout without session is refused (401/419)", [401, 419].includes(r.status), `status ${r.status}`);

  // 7. SPA fallback and frontend headers.
  r = await get("/players");
  check("Client-side route /players serves the SPA", r.status === 200 && (r.headers.get("content-type") ?? "").includes("text/html"), `status ${r.status}`);
  check("Frontend sends a CSP with frame-ancestors", /frame-ancestors/.test(r.headers.get("content-security-policy") ?? ""));
} catch (e) {
  check("Could reach the deployment", false, String(e.message ?? e));
}

for (const x of results) console.log(`${x.ok ? "PASS" : "FAIL"}  ${x.name}${x.ok || !x.detail ? "" : `  (${x.detail})`}`);
const failed = results.filter((x) => !x.ok).length;
console.log(`\n${results.length - failed}/${results.length} checks passed.`);
console.log("Still manual: a real Discord login, then confirm /api/me returns your profile and Sign out clears it.");
process.exit(failed ? 1 : 0);
