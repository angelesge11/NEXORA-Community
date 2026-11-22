# NEXORA
**Play Together. Rise Together.**

Esports and gaming community platform: discover events, register, compete, track results, and build a competitive record.

## Status
| Area | State |
|---|---|
| `apps/web` | Milestones 01-02 UI. Typecheck clean, **27 tests pass**, production build OK. Same-origin API calls only (no backend URL in the bundle). |
| `apps/api` | Milestone 02 backend plus rate limiting and security hardening. **PHP-linted; `ClientIp` unit tests pass (9); Laravel feature tests are written but have not been run** (the build sandbox cannot reach Packagist). |
| Database | Constraints verified on PostgreSQL 16 via reference DDL. Laravel migrations not yet run. |
| Deployment | **Prepared, not deployed or verified.** See `DEPLOYMENT.md`. |
| Discord OAuth | Not verified end to end (needs your credentials). |

Homepage content is sample data (`apps/web/src/data/sample.ts`), labelled in the UI.

## Quick start (Windows PowerShell)
Full details, including prerequisites, are in `DEPLOYMENT.md` section 8.
```powershell
powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1   # builds the Laravel app
cd apps\api; notepad .env; php artisan migrate; php artisan test; php artisan serve
# second window
cd apps\web; npm install; npm test; npm run dev                        # open http://localhost:5173
```
macOS/Linux: use `apps/api/bootstrap.sh`. Always browse via `http://localhost:5173`; Vite proxies `/api`, `/auth` and `/sanctum` to Laravel, exactly like Vercel's rewrites do in production.

## Documentation
`DEPLOYMENT.md` (Vercel, Render, Neon, Discord, env vars, troubleshooting), `SECURITY.md` (controls, findings, limitations, verification status), `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/DESIGN.md`.
