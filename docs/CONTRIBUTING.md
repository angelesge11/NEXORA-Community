# Contributing

Thank you for helping improve NEXORA. This guide describes the repository's current layout and a suggested workflow. Branch naming and commit-message formats are recommendations; no repository hook currently enforces them.

## Development workflow

1. Create a focused branch from the current default branch. Suggested names: `feat/event-check-in`, `fix/profile-validation`, or `docs/api-reference`.
2. Keep changes scoped to one behavior or documentation topic.
3. Follow the existing app-specific patterns: TypeScript/React in `apps/web`, Laravel controllers/requests/resources/services in `apps/api`.
4. Add or update focused tests for behavior changes.
5. Run the relevant checks from the app directory before opening a pull request.
6. Document API, schema, environment, or deployment changes in the corresponding root/docs file.

## Commands

From `apps/web`:

```powershell
npm ci
npm test
npm run typecheck
npm run build
```

From `apps/api`:

```powershell
php artisan test
```

The default PHP test configuration forces in-memory SQLite. PostgreSQL-specific validation can be run with `php artisan test --configuration=phpunit.pgsql.xml` only after configuring the dedicated test database described in [Deployment](../DEPLOYMENT.md). Never point the test suite at a development or production database.

## Coding conventions

- Match the surrounding formatting, naming, and folder structure.
- Keep controllers focused on HTTP concerns. Put request validation in Form Requests, response shaping in API Resources, and shared business rules in services/support classes where that is the existing pattern.
- Enforce authentication, ownership, admin privileges, and business rules in the API. Client-side route guards are not security controls.
- Use explicit allowlists and constrained validation for user input. Do not expose private Discord/account fields in public resources.
- Keep supported game/mode/region values synchronized between `apps/api/config/nexora.php` and `apps/web/src/lib/constants.ts`.
- Preserve same-origin relative API paths; do not embed API hostnames, tokens, or secrets in the frontend.
- Add migrations for schema changes and update `docs/DATABASE.md` and `docs/API.md` when they affect consumers.
- Do not commit `.env` files, credentials, generated dependency directories, or build output.
- Keep documentation claims tied to current implementation. Label planned work and UI-only placeholders explicitly.

## Commits and pull requests

Suggested commit format: short imperative subject, optionally using `feat:`, `fix:`, `docs:`, `test:`, or `chore:` prefixes. Keep commits reviewable and avoid mixing unrelated refactors.

Pull requests should include:

- A summary of behavior or documentation changes and the motivation.
- Relevant tests/checks run and any that could not be run.
- Screenshots for visible UI changes when useful.
- Migration and deployment notes for schema/configuration changes.
- Any known limitations, follow-up work, or required environment updates.

Do not include secrets in descriptions, screenshots, logs, or sample payloads. Report security issues privately to the project owner; the current security policy asks the owner to add a contact method before public release.
