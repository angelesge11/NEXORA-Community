# NEXORA
**Play Together. Rise Together.**

Esports and gaming community platform: discover events, register, compete, track results, and build a competitive record.

## Status
| Area | State |
|---|---|
| Live site | **Deployed and working** on Render (static site + API) with Supabase PostgreSQL. Real Discord login confirmed end to end. |
| `apps/web` | Milestones 01-02 UI. Typecheck clean, 27 tests, production build OK. Same-origin API calls only (no backend URL in the bundle). |
| `apps/api` | Milestone 02 backend with rate limiting and security hardening. **51/51 tests pass** (SQLite and PostgreSQL). |
| Not yet confirmed | The mobile-data rate-limit hop test and Supabase row-level security (see `DEPLOYMENT.md`, `SECURITY.md`). |
| Next | Milestone 03 (events and registration), pending owner go-ahead. |

Homepage content is sample data (`apps/web/src/data/sample.ts`), labelled in the UI.

## Quick start (Windows PowerShell)
Full details, including prerequisites, are in `DEPLOYMENT.md` section 7.
```powershell
powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1   # builds the Laravel app
cd apps\api; notepad .env; php artisan migrate; php artisan test; php artisan serve   # tests use in-memory SQLite, never your real DB
# second window
cd apps\web; npm install; npm test; npm run dev                        # open http://localhost:5173
```
macOS/Linux: use `apps/api/bootstrap.sh`. Always browse via `http://localhost:5173`; Vite proxies `/api`, `/auth` and `/sanctum` to Laravel, exactly like the Render static site's rewrites do in production.

## Documentation
`DEPLOYMENT.md` (Render, Supabase, Discord, env vars, troubleshooting), `SECURITY.md` (controls, findings, limitations, verification status), `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/DESIGN.md`.