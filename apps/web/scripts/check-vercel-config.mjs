// Runs before every build. On Vercel (VERCEL=1) it FAILS the build if the API rewrites still point at the
// placeholder host or are incomplete, so a half-configured deploy can never go live. Locally it only warns.
import { readFileSync } from "node:fs";

const cfg = JSON.parse(readFileSync(new URL("../vercel.json", import.meta.url), "utf8"));
const onVercel = !!process.env.VERCEL;
const problems = [];

const prefixes = ["/api/", "/auth/", "/sanctum/"];
const hosts = new Set();
for (const p of prefixes) {
  const rule = (cfg.rewrites ?? []).find((r) => r.source === `${p}:path*`);
  if (!rule) { problems.push(`missing rewrite for ${p}:path*`); continue; }
  let url;
  try { url = new URL(rule.destination.replace(":path*", "x")); } catch { problems.push(`bad destination for ${p}`); continue; }
  if (url.protocol !== "https:") problems.push(`destination for ${p} must be https`);
  if (url.pathname !== `${p}x`) problems.push(`destination for ${p} must keep the same path prefix`);
  if (/YOUR-RENDER-SERVICE/i.test(url.host)) problems.push(`destination for ${p} still uses the placeholder host (edit vercel.json)`);
  hosts.add(url.host);
}
if (hosts.size > 1) problems.push(`rewrites point at different hosts: ${[...hosts].join(", ")}`);

const last = (cfg.rewrites ?? []).at(-1);
if (!last || last.source !== "/(.*)" || last.destination !== "/index.html") problems.push("SPA fallback must be the LAST rewrite");

if (problems.length) {
  const msg = `vercel.json check:\n - ${problems.join("\n - ")}`;
  if (onVercel) { console.error(msg); process.exit(1); }
  console.warn(`${msg}\n(warning only: not running on Vercel)`);
} else {
  console.log("vercel.json check: OK");
}
