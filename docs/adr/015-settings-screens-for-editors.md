# ADR 015: Build every form settings screen as task-based tabs on Sulu form metadata, in the builder's pattern

## Status

Accepted (2026-12-02). Rendering through Sulu's form view superseded by [ADR 024](024-own-settings-screens.md) (2026-12-07).

## Context

The visual builder ([ADR 014](014-visual-form-builder.md)) gives editors tasks, sentences, a basic/advanced split
and readable text. The other form tabs are still long Sulu forms grouped by how the data is stored: *Details* mixes
publication, privacy, webhooks, payment and website texts; optional values are empty fields whose meaning editors
have to guess; some settings are negative checkboxes ("Disable …"). The project's admin UX rule says the admin is
built for non-technical editors.

Constraints:

- Hosts override the bundle's form XML (`config/forms/fw_form_details.xml`, `fw_form_email.xml`) and add fields
  through `WizardFormAdminSectionInterface`; both must keep working.
- No schema change and no new required configuration ([ADR 012](012-bundle-owned-migrations.md)); stored values
  and the admin payload keep their shape.
- Admin code stays plain JavaScript in the Sulu admin package, without JSX or a separate build
  ([ADR 013](013-frontend-assets-per-context.md)).
- Payment is optional ([ADR 009](009-forms-core-commerce-optional.md)): its settings must not appear without
  `Commerce`.

Several screens (settings, emails, payment, integrations, permissions) are about to be reworked; without one written
pattern each would solve the same questions differently.

## Decision

1. *Replaced by [ADR 017](017-admin-follows-editor-tasks.md): an *Overview* tab comes first, webhooks move to *Settings* and the *Integrations* tab goes away.* **One tab per task, in the order of the work.** A form has, in this order: *Steps & fields*, *Settings*,
   *Emails*, *Payment* (registered by `Commerce`, only when it is installed), *Integrations*, *Submissions*,
   *Insights*. An existing form opens on *Steps & fields*. A new form asks only for the title, saves, and then
   opens *Steps & fields*. Each tab is registered by the context that owns its data and only when the user has
   permission for it ([ADR 006](006-security-model.md), point 6).
2. **Sections read as a task.** A section is named after what the editor wants to do ("After sending", not "Website
   configuration") and has one line of help text below its title. Titles and help lines are translation keys in
   `translations/admin.en.yaml` and `admin.nl.yaml`.
3. **Basic before advanced.** Settings an editor needs for an ordinary form come first. Technical settings (render
   variant, submit label, signing secrets) go into an *Advanced* section at the bottom of the tab.
4. **Switches for optional values, no negative checkboxes.** An optional value gets a switch that says what it does
   ("Limit the number of registrations"); the value field appears only when the switch is on (`visibleCondition`).
   A checkbox always states the positive ("Use a captcha", not "Disable the captcha").
5. *Replaced by [ADR 016](016-settings-sections-in-php.md): the settings section that owns the value derives
   and resolves its switch; the substance below stays.* **Switch states are derived, never stored.** The context's
   admin mapper (`FormSettingsMapper` for `Form`, a
   `WizardFormAdminSectionInterface` implementation for other contexts) computes a switch on read from the stored
   value (a limit is set → on) and resolves it on write (off → the value is cleared). No column, no migration, and
   the stored values stay exactly as before.
6. *Replaced by [ADR 016](016-settings-sections-in-php.md): tabs and sections are built in PHP from settings
   sections; host XML for the settings tabs is no longer read.* **Sulu-native first.** Tabs, sections, help text and `visibleCondition` come from XML form metadata, which stays
   the source of truth, so host overrides and `WizardFormAdminSectionInterface` keep working. A custom Sulu field type
   is only written where Sulu cannot express the task: the webhook card and the sentence editors (conditions, mail
   variables).
7. **One set of UI parts and tokens.** Shared presentation parts live in `assets/admin/shared/ui/`: `Card`,
   `SectionHeader` (title plus help line), `Badge` (neutral or warning) and `SentenceRow`, with the colours,
   spacing, type sizes and radii in `tokens.js` (the values the builder settled on). The builder and every custom
   settings field type use them instead of their own copies.

```mermaid
flowchart LR
    XML[config/forms/*.xml<br/>tabs, sections, help, visibleCondition] --> View[Sulu form view]
    Host[Host XML override] --> XML
    Sections[WizardFormAdminSectionInterface] -->|read: values + derived switches| Payload[Form admin payload]
    Mapper[FormSettingsMapper] -->|read: values + derived switches| Payload
    Payload --> View
    View -->|PUT| Write[Mapper / section write:<br/>switch off clears value]
    Write --> Tables[(fw_* tables, unchanged)]
    UI[assets/admin/shared/ui] --> Builder[Steps & fields builder]
    UI --> Custom[Custom field types:<br/>webhook card, sentence editors]
```

## Consequences

*Positive.* Editors find a setting under the task they are doing and see what an empty value means. Every screen
looks and behaves like the builder. Hosts keep their XML overrides and admin sections, and upgrading needs no
migration because nothing stored changes. Payment and integration settings can be secured per tab.

*Negative.* Moving fields between tabs and sections changes where editors and host documentation find them; the user
guide must follow each move. Derived switches put a small read/write rule in each mapper that needs a test. A host
XML override written against the old *Details* layout keeps its property names but may end up in a different section.

## Alternatives considered

- **A custom React settings application per tab.** Rejected: duplicates Sulu's save, dirty state, validation and
  permission handling, and host XML overrides would stop working.
- **Keep one long *Details* form and only improve labels.** Rejected: the problem is grouping by storage and
  unexplained empty fields, not wording.
- **Store switch states as their own columns.** Rejected: needs migrations and can contradict the value it switches
  (switch on, no limit set).
- **Hide technical settings behind a configuration option.** Rejected: an *Advanced* section keeps them reachable for
  the editors who need them without host configuration.

## Affected contexts

`Form` (`config/forms/*.xml`, `FormSettingsMapper`, `FormAdmin`), `Mail` (emails tab), `Webhook` (integrations tab),
`Commerce` (payment tab, `WizardFormAdminSectionInterface`), `Submission` (submissions tab); admin package
`assets/admin/shared/ui/` and `assets/admin/form/`.

## Enforcement

- Builder node tests in `tests/js` (including `round_trip.test.mjs`) keep the builder's value unchanged while it uses
  the shared UI parts.
- `tests/Functional/Form/FormRoundTripFunctionalTest.php` keeps every stored setting identical when a tab or section moves; mapper unit
  tests cover each derived switch on read and write.
- Code review for the rest: task names, help lines, *Advanced* placement, positive wording and reuse of
  `assets/admin/shared/ui/` are presentation choices no tool can check.
