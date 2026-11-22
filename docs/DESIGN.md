# Design system: anime-pastel

**Direction change (Nov 2026, owner-directed):** NEXORA moved from the original dark graphite / crimson / angular "tactical" identity to an anime-pastel look based on the Sakuga VFX style (https://github.com/finktheartist/sakuga-vfx, MIT). The earlier palette and the "angular, clipped corners, avoid pastel/neon" rules are superseded. Brand name and tagline are unchanged.

## Palette (`tailwind.config.js`)
| Token | Hex | Use |
|---|---|---|
| paper | #FBFAFF | page background (with manga-screentone dots) |
| card | #FFFFFF | panels, inputs |
| wash | #EFEEFF | secondary surfaces, chips |
| ink | #1D1A4A | text, outlines |
| dim | #6A649A | secondary text |
| pri / soft | #8F8DF7 / #B8B3FF | primary buttons, offset shadows |
| pink / pinkdeep | #FF5FA8 / #D4287A | accents and hover (pinkdeep for small text) |
| gold | #8F5A00 | ranks and achievements (text-safe) |
| game.lol/tft/val/cs2/r6 | #1F6F94 / #1B7A5E / #C42F36 / #8F5A0C / #566B7D | per-game accents |

All text/background pairs used for small text were checked to WCAG AA (4.5:1). `pink` (#FF5FA8) is used only for decoration, large display text, and backgrounds with ink text; never for small text on white.

## Type
Dela Gothic One (display, single weight; `font-synthesis-weight: none` prevents fake bold), Zen Maru Gothic (body), JetBrains Mono (scores and times only). Dela Gothic is wide: keep headings short and sizes modest.

## Shape and motion
Sticker look: 3px ink outline, 15px radius, hard lavender offset shadow (`.pop`, `Panel`), text-shadow on hero and profile names (`.sticker`, `.outline-text`). Buttons press down into their shadow (`motion-safe` only). Screentone dot background on `body`.

## Sakuga VFX effects (adopted)
Vendored, unmodified, pinned copies in `apps/web/public/sakuga-vfx/` (commit c3dabb1, MIT): `button.js`, `toast.js`, `tooltip.js`. They are plain scripts that register custom elements and share one fullscreen canvas.

**Where they run:** only inside `PublicLayout` (public pages and `/account`) via `SakugaProvider`.
- **OBS overlays (`/overlay/*`) and admin screens: never.** Those use other layouts, so the scripts are not even downloaded. A future `AdminLayout` must not include `SakugaProvider`. (To allow effects in admin later, wrap it in the provider; that is the only change needed.)
- **`prefers-reduced-motion`:** nothing loads; every control is a native element.
- **Failure or not-yet-loaded:** `SakugaButton` renders a native button with the same look, so behaviour never depends on the effects.

**Where they are used:** `SakugaButton` for real actions (Save profile with a check mark on success, Link/Update game account, Search, Try again); toast for "Profile saved!", "Welcome to NEXORA!" and "Signed out"; tooltip beside Game accounts. Navigation links stay real links (`ButtonLink`), because a link that behaves like a button is worse for keyboard and screen-reader users.

**Rules for using them:** never pass `disabled={false}` to a custom element (React 18 stringifies it and disables the control; use the wrapper); effects must never carry essential information (the inline status text stays); the button's burst reaches 160 px past its edges, so avoid `overflow: hidden` parents; the author has not tested Safari, Firefox, mobile, or screen readers, so neither have we.

## Primitives (`src/design/primitives.tsx`)
Panel, ButtonLink, AnchorButton, SectionHeader, SampleMark, gameBg/gameText; plus Avatar, Logo, StatePanel.
