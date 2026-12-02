# API reference

The Laravel API is defined in `apps/api/routes/api.php` and `apps/api/routes/web.php`. It currently has no version prefix. All routes below are relative to the API origin; the SPA uses same-origin paths through Vite's development proxy or the Render static-site rewrites.

## Conventions

- JSON requests use `Content-Type: application/json`; clients should send `Accept: application/json`.
- Resource responses use a `data` object or array. Paginated Laravel resource collections also include `meta` and `links`.
- Cookie-authenticated SPA calls use the Laravel session cookie. For state-changing calls, obtain `/sanctum/csrf-cookie` and send the decoded `XSRF-TOKEN` value as `X-XSRF-TOKEN`.
- Do not use a bearer token. No API versioning or token-based public client flow is implemented.
- Event dates are ISO 8601 timestamps. The API normalizes organizer-supplied event dates to UTC.

## Authentication and health

| Method and path | Access | Behavior |
|---|---|---|
| `GET /` | Public | Returns `{"name":"NEXORA API"}`. |
| `GET /auth/discord/redirect` | Public, session | Starts Discord OAuth2 using the `identify` scope. Redirects to Discord or back to `/sign-in` with an error code if OAuth is not configured. |
| `GET /auth/discord/callback` | Public, session | Validates the one-time session `state`, exchanges the code server-side, logs the user in, and redirects to `/account`. |
| `GET /sanctum/csrf-cookie` | Public, session | Sets the CSRF cookie used by the SPA for state-changing requests. |
| `GET /api/health` | Public | Returns `{"status":"ok"}`. |
| `GET /up` | Public | Laravel health route used by the Render API service health check. |

OAuth callback errors redirect to `/sign-in?error=...`; codes include `not_configured`, `discord_denied`, `state_invalid`, and `discord_failed`.

## Player endpoints

| Method and path | Access | Request/query | Result |
|---|---|---|---|
| `GET /api/me` | Signed-in player | — | Current account: `id`, `role`, `discord_username`, and `profile`. |
| `PATCH /api/me/profile` | Signed-in player | Optional fields shown below | Updated current-account object. |
| `PUT /api/me/game-accounts/{game}` | Signed-in player | `account_name` required; `region` optional/null | Updated current-account object. Creates or replaces this user's account for that game. |
| `DELETE /api/me/game-accounts/{game}` | Signed-in player | — | Updated current-account object. |
| `POST /api/auth/logout` | Signed-in player | — | `204 No Content`; invalidates the session and rotates the CSRF token. |
| `GET /api/players` | Public | `search` optional, `page` optional | Paginated public player profiles; page size 24. |
| `GET /api/players/{username}` | Public | Username path parameter | One public profile or `404`. |
| `GET /api/me/registrations` | Signed-in player | — | Current player's active registrations, sorted by event start time. |

Profile update fields and validation:

| Field | Rule |
|---|---|
| `username` | Optional; 3–24 characters, letters/numbers/underscore only, unique. Input is lowercased before validation. |
| `display_name` | Optional; required when supplied; 1–40 characters. |
| `bio` | Optional, nullable; max 280 characters. |
| `region` | Optional, nullable; one of `NA`, `LATAM`, `BR`, `EUW`, `EUNE`, `TR`, `MENA`, `KR`, `JP`, `SEA`, `OCE`, `OTHER`. |

Supported `game` path values are `lol`, `tft`, `val`, `cs2`, and `r6`. `account_name` is 2–64 characters. For the Riot-backed catalog entries (`lol`, `tft`, `val`), it must be in `Name#TAG` form. `region` is optional and uses the same region allowlist. Game-account ownership is not verified by a publisher.

Example:

```http
PATCH /api/me/profile
Content-Type: application/json
Accept: application/json
X-XSRF-TOKEN: <csrf-cookie-value>

{"username":"nexora_player","display_name":"Nexora Player","bio":"Ready to compete.","region":"NA"}
```

## Public event endpoints

| Method and path | Access | Request/query | Result |
|---|---|---|---|
| `GET /api/events` | Public | `game`, `when`, `page` | Paginated events; page size 12. `when` is `upcoming` (default), `ongoing`, `past`, or `all`. `game` is one of the supported game codes. |
| `GET /api/events/{slug}` | Public | Permanent event slug | Public event resource; drafts return `404`. |
| `GET /api/events/{slug}/participants` | Public | `page` optional | Paginated registered/checked-in participants; page size 50. |
| `GET /api/events/{slug}/registration` | Signed-in player | — | Current player's registration resource, or `{"data":null}` if none exists. |
| `POST /api/events/{slug}/registration` | Signed-in player | No request body | Creates/reenables the registration; returns `201`. |
| `DELETE /api/events/{slug}/registration` | Signed-in player | — | Cancels the current player's active registration. |
| `POST /api/events/{slug}/registration/check-in` | Signed-in player | No request body | Checks in the current player when eligible. |

Public event resources include the game/mode and labels, status, timestamps, capacity, approval requirement, registered and waitlist counts, spots left, and registration state. Participant responses contain public profile fields and a `checked_in` boolean; pending/waitlisted/rejected entries and Discord/game-account identifiers are not returned publicly.

Example event response:

```json
{
  "data": {
    "slug": "community-cup-ab12",
    "title": "Community Cup",
    "description": "Open registration.",
    "game": "val",
    "game_label": "VALORANT",
    "mode": "5v5",
    "mode_label": "5v5",
    "status": "published",
    "starts_at": "2030-07-12T18:00:00+00:00",
    "registration_opens_at": "2030-07-01T00:00:00+00:00",
    "registration_closes_at": "2030-07-11T18:00:00+00:00",
    "check_in_opens_at": "2030-07-12T17:30:00+00:00",
    "check_in_minutes": 30,
    "capacity": 40,
    "requires_approval": false,
    "registered_count": 12,
    "waitlist_count": 0,
    "spots_left": 28,
    "registration_state": "open"
  }
}
```

`GET /api/me` and profile/game-account mutations return this account shape (example values are illustrative):

```json
{
  "id": 42,
  "role": "player",
  "discord_username": "example_player",
  "profile": {
    "username": "example_player",
    "display_name": "Example Player",
    "bio": null,
    "region": "NA",
    "avatar_url": null,
    "member_since": "2026-11-20T12:00:00+00:00",
    "game_accounts": [
      {"game": "val", "account_name": "Example#NA1", "region": "NA"}
    ]
  }
}
```

Registration requires a linked account for the event's game. It can fail if the event is not published, the registration window is closed/not open, the player is already active or was rejected, or the account is missing. An approved registration occupies a slot if available, otherwise it joins the waitlist; events requiring approval begin in `pending`.

## Organizer endpoints

All `/api/admin/*` routes require a valid session and `users.role = admin`. The role check is enforced by backend middleware, not just by the web UI.

| Method and path | Request/query | Result |
|---|---|---|
| `GET /api/admin/events` | `page` optional | Paginated organizer events; page size 25, including drafts and pending counts. |
| `POST /api/admin/events` | Event fields below | Creates a draft and returns `201`. |
| `GET /api/admin/events/{id}` | Numeric event ID | Organizer event resource. |
| `PATCH /api/admin/events/{id}` | Any subset of event fields | Updates an editable draft/published event. |
| `PATCH /api/admin/events/{id}/status` | `{"status":"published"}` (or `cancelled`, `completed`) | Changes status if the transition is allowed. |
| `DELETE /api/admin/events/{id}` | — | Deletes a draft only; returns `204`. |
| `GET /api/admin/events/{id}/registrations` | `status` optional, `page` optional | Paginated organizer registrations; page size 100. |
| `PATCH /api/admin/events/{id}/registrations/{registrationId}` | `{"action":"..."}` | Applies an allowed organizer action. |
| `GET /api/admin/audit-logs` | `page` optional | Paginated audit entries; page size 50. |

Event creation requires:

```json
{
  "title": "Community Cup",
  "description": "Open registration.",
  "game": "val",
  "mode": "5v5",
  "starts_at": "2030-07-12T18:00:00Z",
  "registration_opens_at": "2030-07-01T00:00:00Z",
  "registration_closes_at": "2030-07-11T18:00:00Z",
  "check_in_minutes": 30,
  "capacity": 40,
  "requires_approval": false
}
```

`description` may be null and is limited to 4,000 characters. Title is 3–120 characters. Game/mode must be a configured combination. `starts_at` must be in the future when creating; registration must open before it closes, and close no later than event start. `check_in_minutes` is 0–1440, capacity is 1–1000, and `requires_approval` must be boolean. For `PATCH`, submitted fields are optional but cross-field/time validation still applies to the combined event.

Allowed registration actions are `approve`, `reject`, `promote`, `check_in`, `undo_check_in`, and `remove`. Each action is checked against the registration's current state and event capacity. Invalid transitions return `422`.

## Errors and throttling

| Status | Meaning |
|---|---|
| `401` | Missing/expired player session on a protected route. |
| `403` | Non-admin access to an organizer route, rejected registration, or other forbidden action. |
| `404` | Unknown resource; public draft events are intentionally indistinguishable from missing events. |
| `409` | Conflict such as a duplicate active registration or repeated check-in. |
| `422` | Validation error or business-rule refusal. Laravel validation responses include `message` and field-level `errors`; business-rule refusals include `message`. |
| `429` | Rate limit reached. The configured response includes a message, `code: "rate_limited"`, and `retry_after`. |

The global API default is 60 requests/minute per resolved client IP. OAuth start/callback default to 10/minute per IP; profile edits, game-account mutations, logout, and event registration actions default to 10/minute per user; admin routes default to 60/minute per admin. Defaults can be overridden with the `RATE_LIMIT_*` environment variables in `config/ratelimits.php`.

Unauthenticated API requests return JSON rather than redirecting to a web login page. API 404 responses use a generic message. The API does not currently publish a formal OpenAPI specification.
