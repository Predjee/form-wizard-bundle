# ADR 020: The server decides, the browser shows, and the frontend holds to a written contract

## Status

Accepted (2026-12-04). Amended on acceptance after the FW-981 audit: rule 4 names the importmap nonce, rule 8
says how the budget is measured.

## Context

[ADR 013](013-frontend-assets-per-context.md) settles where frontend code lives and what a host builds: Stimulus
controllers through AssetMapper without a build for the website, a plain JavaScript package on Sulu's admin build for
the admin. It does not say how that code must behave.

Today the website already follows good habits that are nowhere written down: live validation and the receipt arrive as
server-rendered Turbo Stream fragments, controllers load lazily (`fetch: lazy` in `assets/package.json`), decision logic
lives in DOM-free modules tested in `tests/js` (`stepper.js`, `receipt_preview.js`, `condition_rules.js`), and the
stylesheet exposes 117 custom properties next to the `yw_class` hook. Rich text goes through `sanitize_html`; one
`|raw` (the consent link) and one `innerHTML` (the server-rendered repeatable row prototype) exist, both on trusted
input.

[ADR 019](019-order-in-core-shop-in-bridge-product-in-pim.md) adds money on the website (order summary, VAT number
check, sold-out states), money actions in the admin (refunds) and a second package, the shop bridge, that renders a
catalogue and a cart. Without written rules, each of those decides again how to compute, format, escape, style and
announce, and the bridge drifts from the bundle.

## Decision

**Website**

1. **The server decides, the browser shows.** No price, tax, total, availability or validity is calculated in
   JavaScript. Live updates are server-rendered fragments over Turbo Streams. The only logic duplicated in JavaScript
   is the condition evaluator, kept identical by test ([ADR 011](011-one-condition-evaluator.md)).
2. **Progressive enhancement.** Every step and message works with a plain form post; JavaScript makes it live.
3. **Money is formatted on the server** for the form's locale, never from JavaScript numbers.
4. **Strict CSP.** No inline `<script>`, inline event handlers, inline `style`, `eval` or `new Function` in website
   templates and controllers; the website part runs under `script-src 'self'; style-src 'self'`. The one inline
   script on a form page is AssetMapper's importmap in the host layout, which the bundle does not render: a host
   with a strict CSP gives it a nonce (`importmap('app', { nonce: ... })`) and adds that nonce to `script-src`. Mail
   templates are exempt, because mail clients need inline styles.
5. **No HTML from data.** Templates rely on Twig autoescape; `|raw` only on an allowlist of values built with escaping;
   rich text through `sanitize_html`. Controllers insert server-rendered markup only, never strings built from input.
6. **Accessible by default, WCAG 2.2 AA:** an error summary per step, live totals in a polite live region, managed
   focus on step change and on blocking messages, minimum target size, `prefers-reduced-motion` respected.
7. **Styling API.** The stylesheet sits in cascade layers `yiggle.tokens`, `yiggle.base` and `yiggle.components`, so
   host styles win without specificity. Custom property names listed in the user docs and `yw_class` names are
   covered by the backward compatibility promise; other selectors are not.
8. **Budget.** At most 15 kB gzip JavaScript from the bundle per form page, controllers lazy, no layout shift from
   live fragments. The budget counts every website controller and module of the bundle, each gzipped, as if one page
   loaded them all; AssetMapper serves them unchanged apart from import paths, so the source files are the measure.
9. **Cache-friendly.** Personal fragments (order summary, cart badge) load in lazy `turbo-frame`s, so pages keep the
   shared-cache behaviour of [ADR 018](018-form-pages-and-http-cache.md).
10. **Template blocks are an extension point** ([ADR 008](008-extension-model.md)): the documented blocks are covered by
    the backward compatibility promise. So are the Stimulus identifiers `yiggle--hive-bundle--*` (UX package
    `@yiggle/hive-bundle`). The identifiers from before the rename to Yiggle Hive (`yiggle--form-wizard-bundle--*`,
    package `@yiggle/form-wizard-bundle`) are deprecated since 0.6 and no longer registered; see UPGRADE.md.

**Admin**

11. **Settings sections in PHP first** ([ADR 016](016-settings-sections-in-php.md)); custom components only where an
    action needs a dialog.
12. **Components from the shared UI kit** in `assets/admin/shared/ui`, extended with money, status and consequence
    dialog components; state in pure modules tested in `tests/js`.
13. **Text nodes only:** no `dangerouslySetInnerHTML`, no HTML strings from data.

**Bridge.** The shop bridge follows the same rules and styles itself with the same tokens.

```mermaid
flowchart LR
    Browser[Browser: Stimulus, text and focus] -->|form post or fetch| Server[Server: validate, price, decide]
    Server -->|full page or Turbo Stream fragment| Browser
    Server -->|formatted money, escaped text| Twig[Twig blocks, tokens, yw_class]
    Twig --> Browser
```

## Consequences

*Positive.* Money can only be wrong in one place. Hosts can run a strict CSP. Restyling is a token override, not a
fight with selectors, and the bridge looks like part of the same product. Accessibility and XSS rules become checks
instead of review comments.

*Negative.* Each live update costs a server round trip, which a client-side calculation would avoid. Moving the
stylesheet into cascade layers changes precedence for hosts that relied on the bundle's specificity; UPGRADE.md must
say so. The token names become a contract that only grows in a minor release.

## Alternatives considered

- **Client-side price and tax calculation for instant feedback:** duplicates domain rules in a second language,
  invites tampering and drift; the existing Turbo Stream receipt is fast enough.
- **A component framework or build step on the website (React, Vue, Vite):** breaks ADR 013's no-build promise for
  hosts and shared hosting, for no capability the server-rendered approach lacks.
- **Web components shipped by the bundle:** shadow DOM blocks host styling and complicates forms and accessibility;
  tokens and `yw_class` already give hosts control.
- **Leave rules to review:** has worked so far, but money and a second package raise the cost of a miss.

## Affected contexts

`Submission` and `Commerce` (website templates and controllers), `Form`, `Mail` and `Shared` (admin package), and the
stylesheet in `assets/styles`.

## Enforcement

- FW-982: tests fail on non-allowlisted `|raw`, `innerHTML`-style sinks and `dangerouslySetInnerHTML`.
- FW-981b: browser smoke test under a strict CSP header with an axe check; JavaScript size budget as a test in
  `tests/js`.
- Rule 1 (server decides) is checked in code review, because no tool can tell display logic from a decision; the
  functional tests in FW-985 render every money state without JavaScript, which catches a decision that only exists
  in the browser.
