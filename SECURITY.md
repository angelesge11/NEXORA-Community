# Security

## Reporting

Report suspected vulnerabilities privately to the project owner. The project still needs to publish a dedicated security contact before public release; do not disclose sensitive details in a public issue.

## Security model

Players authenticate with Discord OAuth2 (`identify` scope). Laravel owns the authorization-code exchange and issues a Sanctum-compatible session cookie. The browser uses the public website origin and does not receive a Discord access token or API bearer token.

## Implemented controls

| Area | Control |
|---|---|
| OAuth | Random session-bound state checked with `hash_equals` and consumed on callback; code exchange occurs server-side. |
| Session and CSRF | Session ID regenerated at login; logout invalidates the session and rotates the CSRF token. Sanctum stateful middleware protects writes. Production configuration uses a secure, HttpOnly, SameSite cookie. |
| Authorization | Account routes require `auth:sanctum`; mutations use the authenticated user. Admin routes additionally check the database role on each request. |
| Admin lifecycle | No HTTP role-grant route. `nexora:make-admin` grants/revokes roles and writes audit records. |
| Validation | Form Requests, bounded input lengths, username and region allowlists, game/mode constraints, and registration state rules. |
| Public response fields | Explicit API Resources omit Discord IDs, roles, and login data from public profiles. Public event participants include only registered/checked-in players. |
| Registration consistency | Database transactions and event-row locks coordinate capacity-sensitive registration actions and waitlist promotions. |
| Rate limiting | Named per-IP/per-user limiters are configured in `config/ratelimits.php`; client IP resolution counts configured trusted proxy hops rather than trusting the entire forwarded chain. |
| Response headers | API middleware sets restrictive content, framing, referrer, permissions, and production HSTS headers; sensitive API/auth responses are `no-store`. |
| Database | Foreign keys, unique constraints, PostgreSQL checks, and RLS on the event/registration/audit tables. Additional Supabase table RLS is an operator task. |
| Test isolation | Default PHPUnit config forces in-memory SQLite; the PostgreSQL test config targets a dedicated test database, with a bootstrap guard against unsafe targets. |
| Secrets | Runtime credentials belong in local ignored `.env` files or hosting secret configuration. Never place them in source, documentation, frontend variables, or logs. |

## Known limitations and operational risks

- The API service hostname is discoverable in deployment configuration. Same-origin rewrites do not stop direct API calls; infrastructure must do so if direct access needs to be blocked.
- Incorrect `TRUSTED_PROXY_HOPS` can cause visitors to share a rate-limit bucket or make IP-based limits inaccurate. Verify from separate networks.
- OAuth callback `code` and `state` appear in the callback URL and may be present in infrastructure access logs; codes are short-lived and single-use.
- Linked game accounts are public and self-reported. No official game API verifies ownership.
- There is no account deletion, “log out everywhere,” team/competition moderation suite, or web-based admin role workflow.
- On Supabase, the migrations enable RLS only for `events`, `event_registrations`, and `admin_audit_logs`. Operators must secure other exposed tables against the Supabase Data API.
- `DB_SSLMODE` is declared in templates but is not read by `config/database.php`; TLS must currently be specified in `DB_URL`.
- The `render.yaml` API rewrite destination is a configured hostname and needs review if services are recreated. It is not an access-control boundary.

## Credential exposure follow-up

A previous tracked version of `apps/api/docker/entrypoint.sh` included literal runtime credential values in missing-variable hints. The hints have been replaced with generic instructions in the current file. Because the file is tracked, changing the working copy does not remove prior values from Git history or any remote clones. If that revision was pushed or otherwise shared, rotate the exposed Laravel application key, database credentials, and Discord OAuth client secret; then review repository history/access and redeploy using secret environment configuration. Do not copy the old values into tickets, chat, logs, or replacement documentation.

## Verification

Run the API and web test/build commands in the root [README](README.md). `apps/web/scripts/verify-deployment.mjs` performs harmless browser-origin checks but does not prove real Discord login or every application workflow. Verify the deployed service and proxy behavior directly before claiming a live deployment is secure or operational.
