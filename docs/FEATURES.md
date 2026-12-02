# Feature status

This page describes behavior found in the current source, not a deployment guarantee. A route or component may exist without the corresponding capability being complete; status is called out below.

## Implemented

| Feature | Current behavior | Main implementation |
|---|---|---|
| Player accounts | Discord OAuth2 sign-in; user/profile creation on first login; update of Discord identity and avatar on later login; session logout. | `apps/api/app/Http/Controllers/DiscordAuthController.php`, `PlayerAccountService.php`, `apps/web/src/features/auth/` |
| Player profiles | Edit username, display name, bio, region; public profile pages and searchable/paginated player directory. Public output excludes Discord ID and role. | `MeController.php`, `PlayerController.php`, `ProfileResource.php`, `apps/web/src/pages/Account.tsx`, `Players.tsx`, `PlayerProfilePage.tsx` |
| Game accounts | Add/update/remove one self-reported account per supported game and display it publicly. Riot ID shape is validated for League of Legends, TFT, and VALORANT. Ownership is not verified and no publisher API is called. | `UpsertGameAccountRequest.php`, `game_accounts` migration, `Account.tsx` |
| Game catalog | League of Legends, TFT, VALORANT, Counter-Strike 2, and Rainbow Six Siege. Available event modes are configured in `apps/api/config/nexora.php`. | `apps/api/config/nexora.php`, `apps/web/src/lib/constants.ts` |
| Event discovery | Filter public events by game and time (`upcoming`, `ongoing`, `past`); view event details, capacity counts, and public registered/check-in participants. Drafts are not public. | `EventController.php`, `EventResource.php`, `Events.tsx`, `EventDetail.tsx` |
| Individual registration | A signed-in player with a linked account for the event game can register, cancel, and check in during the configured window. Approval-required events use pending status. Capacity uses a first-come waitlist and automatic promotion. | `EventRegistrationService.php`, `RegistrationRules.php`, `EventRegistrationController.php`, `RegistrationBox.tsx` |
| Player event list | A signed-in player can view active registrations and waitlist position from their account page. | `MyRegistrationsController.php`, `Account.tsx` |
| Organizer controls | Admins can create/edit events, publish/cancel/complete them, delete drafts, filter and act on registrations, and review audit logs. Admin role grants/revokes are CLI-only. | `apps/api/app/Http/Controllers/Admin/`, `EnsureAdmin.php`, `MakeAdmin.php`, `apps/web/src/pages/admin/` |
| Audit records | Event create/update/status/delete, registration decisions, and admin role grants/revokes are recorded in `admin_audit_logs`. | `AuditLog.php`, admin controllers, `MakeAdmin.php` |
| User-interface feedback | Loading/error/empty states, form validation feedback, and local toast/effect feedback are implemented in the web UI. These are not a server-side notifications system. | `apps/web/src/design/StatePanel.tsx`, `apps/web/src/features/sakuga/` |

## Partial or placeholder UI

| Route/area | What exists | What is not implemented |
|---|---|---|
| Home (`/`) | Landing page; some showcase content comes from `apps/web/src/data/sample.ts` and is labelled as sample. | The sample content is not a live tournament/results feed. |
| Team page (`/teams`) | Placeholder page. | Team creation, membership, team profiles, and team API/schema. |
| Live match center (`/live`) | Placeholder page. | Live scores, standings, brackets, match updates, and broadcast infrastructure. |
| Leaderboards (`/leaderboards`) | Placeholder page. | Ranking calculation and leaderboard API/data. |
| Hall of Fame (`/hall-of-fame`) | Placeholder page. | Champion archive and awards data. |
| Player competitive record | Profile page has a section describing future competitive history. | Match history, statistics, and achievements. |
| OBS overlay (`/overlay/:game`) | Route and transparent overlay layout exist. | Dynamic overlay data, match state, and publisher integrations. |

## Planned / not implemented

The following are not supported by current API routes, migrations, or services:

- Teams, team membership, duos, and team registration.
- Tournament brackets, stages, rounds, matches, map veto, or match-result reporting.
- TFT lobby placement/scoring workflows.
- Player/team rankings, statistics, achievements, and awards.
- Server-side notification delivery or notification preferences.
- Discord bot functionality or Discord server integration.
- Official game-account verification and game publisher APIs.
- Profile picture uploads, account deletion, and self-service admin role management.
- Real-time broadcasting and live tournament updates.

Do not treat these items as available product features until implemented and covered by tests. See [API](API.md) and [Database](DATABASE.md) for the corresponding current endpoint/schema boundaries.
