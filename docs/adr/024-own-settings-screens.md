# ADR 024: Render the Yiggle Hive settings screens ourselves, as one document with an index

## Status

Accepted (2026-12-07). Supersedes [ADR 017](017-admin-follows-editor-tasks.md) point 3 (collapsed sections with a
toggle field) and the part of [ADR 015](015-settings-screens-for-editors.md) that renders settings through Sulu's form
view.
Amended (2026-12-11): the deprecated `collapsed()` and toggle field are removed in 0.6 instead of kept until 2.0
([ADR 030](030-target-architecture-before-1-0.md)).
Point 6 amended: the tokens follow the Yiggle Hive brand instead of Sulu's palette ([ADR 040](040-own-admin-look.md)).

## Context

The settings tabs of a form (*Settings*, *Emails*, *Payment*), the shop settings and the discount code screens are
Sulu form views. Their fields come from PHP sections ([ADR 016](016-settings-sections-in-php.md)); Sulu renders them.
Sulu's form view has no section that can collapse, so ADR 017 made opening a section a form field: a
`fw_section_toggle` field first in every collapsed section, with a reserved payload value, and a `visibleCondition`
on that value for every other field of the section.

In use this does not work well. Opening a section behaves like a setting, not like navigation. A section jumps open
when it has a validation error. The summary sits apart from the fields. Keyboard and screen reader users get no
disclosure pattern. Every fix runs into the same limit: the layout, the save flow and the error handling belong to
Sulu's form renderer. This is also where the "Sulu forms, only neater" feeling comes from.

The builder ([ADR 014](014-visual-form-builder.md)) and the inbox ([ADR 022](022-admin-workspaces-over-records.md))
are already our own views inside the Sulu shell, so the pattern exists.

## Decision

1. **Own views inside the Sulu shell.** Sulu keeps the navigation, tabs, URLs, permissions, locale, toolbar and
   dialogs. Each settings screen is a view registered in Sulu's `viewRegistry` that renders the screen itself:
   - `yiggle_hive.settings_document` for the form tabs *Settings*, *Emails* and *Payment*;
   - the same view for the shop settings (`CommerceAdminKeys::SHOP_SETTINGS_VIEW`) and the discount code and code
     series details.

   `FormAdmin` and `CommerceAdmin` register these with `createViewBuilder()` instead of `createFormViewBuilder()`.
   The view URLs stay the same.
2. **The server contract stays.** Sections are still `FormSettingsSectionInterface` services built with
   `SettingsSectionBuilder`. The API resources, payload keys, `_readOnly`, `_hidden`, `_summaries`, validation (422
   with `property`) and permissions do not change. A new endpoint, `GET /admin/api/hive/settings-schema/{screen}`,
   returns the sections and fields as JSON for the view: title, help, fields with type, label, width, required,
   choices, conditions and parameters. `SettingsMetadataFactory` builds it from the same section definitions it
   builds Sulu's form metadata from today, so a host section appears without host JavaScript.
3. **One document with an index, nothing collapses.**
   - Every section is always open. A sticky index on the left lists the sections, each with its one-line summary
     (`FormSettingsSummaryInterface`, recomputed in the browser while typing where the summary has a client
     formula, otherwise the server's).
   - The index marks a section *Changed*, *Error* or *Needs attention*, follows the scroll position, and jumps on
     click.
   - Technical sections (`SettingsSectionBuilder::technical()`, replacing `collapsed()` for that purpose) are listed
     apart under *For administrators* and drawn quieter.
   - Below 1100px the index becomes a scrollable row of tabs.
4. **Dependent settings sit under what enables them.** A switch or choice that enables settings shows them directly
   below, indented, only while it is on. Field `visibleCondition`s keep working the same way.
5. **Our own save flow.**
   - The toolbar names how many sections changed.
   - *Save* is disabled without changes, and *Undo changes* restores the last saved state.
   - A failed save marks the fields and the index and focuses the first error.
   - Leaving with unsaved changes asks with Sulu's own dialog.
   - Consequences show beside the field before saving, such as who gets mailed when the IBAN changes or what
     *never delete* means.
6. **One component set.** `assets/admin/shared/ui` grows into the components every Yiggle Hive screen uses:
   - `SettingsDocument`, `SettingsIndex`, `Section`, `FieldRow`;
   - `Switch` (`role="switch"`), `ChoiceCards`, `Note`;
   - the existing `MoneyText`, `StatusBadge` and `ConsequenceDialog`.

   Sulu components are used inside them where they fit (text editor, media and page selection, date). Tokens stay
   in `tokens.js`; their look follows the Yiggle Hive brand ([ADR 040](040-own-admin-look.md)).
7. **Accessibility is part of done.**
   - WCAG 2.2 AA throughout.
   - Errors are tied to their field with `aria-describedby`.
   - The save state is announced in a live region.
   - Focus stays visible.
   - Everything works by keyboard.
   - Motion respects `prefers-reduced-motion`.
8. **Hooks stay outside MobX observers.** Sulu's mobx-react 5 turns an `observer()` function into a class, so a
   component with hooks is rendered by a hook-free observer shell. `tests/js/admin_observer_hooks.test.mjs` already
   enforces this.

## Consequences

*Positive.*
- Editors get one readable page per task, with state, changes and errors visible in the index.
- The toggle field and its reserved payload value go away.
- The save flow and the error handling are ours to make right.
- The catalog screens of 0.7 start on the same components instead of on Sulu's form view.

*Negative.*
- We own a renderer: field types, conditions, read-only mode and error mapping in JavaScript, with tests.
- Sulu field types that a host adds to its own section need a mapping to a Sulu field component. The view falls back
  to Sulu's field registry for types it does not know, so a host section still renders.
- 0.6.0 waits for this work.

**BC.** The `fw_section_toggle` field type, its reserved payload key and `SettingsSectionBuilder::collapsed()` are
deprecated and do nothing from 0.6 on. `collapsed()` becomes an alias of `technical()` for technical sections and is
ignored otherwise. A host overriding the settings form XML or metadata loses that override; settings are PHP sections
since ADR 016.

## Alternatives considered

- **A separate admin application next to Sulu:** loses Sulu's navigation, permissions, locale and activity log, which
  would all have to be rebuilt; two admins confuse editors.
- **Keep Sulu's form view, show all sections open with an index beside it:** quick, but the save flow, error
  handling and layout stay Sulu's, so the "Sulu forms, only neater" problem stays.
- **Collapsible sections in our own view:** possible, but an always-open document with a summarising index is easier to
  scan and hides no errors.

## Affected contexts

`Form` (settings sections, schema endpoint, admin views), `Mail` and `Commerce` (their sections and screens),
`Webhook` (connections section), `Shared` (admin component set).

## Enforcement

- `tests/Functional/Form/SettingsSchemaFunctionalTest.php`: the schema endpoint lists every section and field of each
  screen, respects `_hidden`, and matches what the resources accept, so the renderer cannot drop a setting.
- `tests/js/settings_document*.test.mjs`: index marks, dependent fields, the save state and error mapping as pure
  logic.
- `tests/js/admin_observer_hooks.test.mjs`: no hook component inside `observer()`.
- `tests/Browser/settings.spec.mjs`: keyboard walk through a settings screen, a failed and a successful save.
- Code review against this ADR for new screens: a Yiggle Hive settings screen uses `SettingsDocument`, never Sulu's
  form view.
