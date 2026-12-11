# ADR 040: Give the Yiggle Hive screens their own look inside Sulu's chrome

## Status

Accepted (2026-12-11). Supersedes the part of [ADR 024](024-own-settings-screens.md) point 6 that keeps the tokens "aligned with
Sulu's palette".

## Context

- Every Yiggle Hive screen takes its colours, radii and spacing from `assets/admin/shared/ui/tokens.js`, which copies
  Sulu's admin palette: teal `#52b6ca`, 3 px corners, 4–8 px gaps, no depth.
- The result is square buttons packed tightly together on almost every screen. The playful, sketch-like feel of the
  first designs is gone, and editors who work in the inbox and the builder every day find the screens cramped.
- Yiggle Hive is a large product inside Sulu with its own brand (`docs/brand`): navy `#0F172A`, amber `#F5A524`, slate
  `#64748B`, warm paper `#FAF9F6`, and Inter as its typeface. The admin shows none of it.
- Sulu's own chrome (navigation, toolbar, the list views Sulu renders) is shared with the host's pages, snippets and
  media. Changing it would change screens Yiggle Hive does not own.
- Sulu ships `Open Sans` as self-hosted files; a font loaded from a third-party CDN would send every editor's IP
  address to that CDN and needs a `font-src` exception in a host's Content Security Policy.
- Amber on white has a contrast of about 2:1, below the 4.5:1 WCAG 2.2 AA asks for text.

## Decision

1. **Hive screens carry the Yiggle Hive brand.** Every screen Yiggle Hive renders itself (inbox, builder, settings
   documents, overview, processing dashboard) takes its look from `assets/admin/shared/ui/tokens.js`, which follows the
   brand instead of Sulu:
   - colours: ink navy `#0F172A`, accent amber `#F5A524`, muted slate `#64748B`, canvas warm paper `#FAF9F6`, surfaces
     white, lines warm grey; status colours (success, waiting, danger, information) each with a pale wash;
   - shape: rounded fields and cards (about 12 px and 18 px), pill-shaped buttons, chips and segmented controls;
   - space: a larger base gap (8, 12, 20 px) and controls at least 40 px high;
   - depth: a soft two-layer shadow on cards and a stronger one on lifted or dragged items;
   - motion: short transitions (about 200 ms) on state changes only, never decorative loops.
2. **Sulu's chrome stays Sulu's.** The navigation, the view toolbar and any list or form Sulu renders keep Sulu's look.
   A Hive screen does not restyle anything outside its own root element.
3. **Own components are the default.** A Hive screen builds on the components in `assets/admin/shared/ui`. A Sulu
   component is used where it brings behaviour Yiggle Hive should not rebuild: the text editor, media and page
   selection, the date picker, `Dialog`, `Loader`. It is wrapped by a Hive component, never restyled inside.
4. **Text in the accent colour is dark amber.** Amber `#F5A524` is a fill, a border or an icon on a dark ground, never
   text on a light one. Text and icons that must read in the accent colour use `#B45309` or darker (4.5:1 or more on
   white and on the warm paper).
5. **Inter, self-hosted.** The admin uses Inter, the brand typeface, from a `woff2` file shipped with the bundle's
   admin assets: one variable font, subset to Latin and Latin Extended, under the SIL Open Font License 1.1 with the
   licence file next to it. It falls back to `system-ui`. No font is loaded from a third-party host.
6. **What does not change.**
   - WCAG 2.2 AA, a visible focus ring, full keyboard use and screen reader labels, as in ADR 024 point 7.
   - Every transition and animation is switched off under `prefers-reduced-motion: reduce`.
   - Admin code holds no business logic; the server decides and validates.

## Consequences

**Positive**

- Editors see Yiggle Hive as one product, with room between controls and a clear primary action.
- The tokens and components decide the look in one place, so a later change of brand touches one file.
- No third-party request leaves the admin, and a strict host CSP keeps working.

**Negative**

- A Hive screen and a Sulu screen next to it look different; the boundary is the view's content area.
- Yiggle Hive rebuilds controls Sulu already has (buttons, inputs, selects, checkboxes) and owns their accessibility.
- The font file adds about 100 KB to the admin build, loaded once and cached.

## Alternatives considered

- **Stay aligned with Sulu's palette:** keeps the cramped screens editors complained about and hides the brand.
- **Restyle Sulu's components with CSS overrides:** breaks with every Sulu release and leaks into the host's screens.
- **Theme all of Sulu's admin:** changes screens Yiggle Hive does not own and that hosts may theme themselves.
- **Inter from Google Fonts:** sends editors' IP addresses to a third party and needs a CSP exception.
- **Sulu's Open Sans:** no extra file, but the admin would not match the brand, the website forms or the mails.

## Affected contexts

`Shared` (admin tokens and components); the admin screens of `Form`, `Submission`, `Notification`, `Processing` and
the money contexts.

## Enforcement

- `tests/js/admin_observer_hooks.test.mjs` and the DOM sink allowlist keep applying to the new components.
- The token set gets a node test that checks the contrast of every text and background pair it defines against
  WCAG 2.2 AA and fails on amber `#F5A524` as a text colour; it lands with the tokens.
- No tool checks that a screen leaves Sulu's chrome alone or wraps a Sulu component instead of restyling it, as both
  are CSS selectors spread over many files: code review against points 2 and 3.
