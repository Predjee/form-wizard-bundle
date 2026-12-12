# ADR 014: Build the visual form builder as a Sulu field type that edits the existing `steps` value

## Status

Accepted (2026-11-30). Since 0.6 every parity row is done and `builder` is the default; `blocks` is deprecated.
Amended (2026-12-11): the block editor and `admin.form_editor` are removed in 0.6, not kept until 2.0
([ADR 030](030-target-architecture-before-1-0.md): no compatibility layers before 1.0).

## Context

Editors build a form on the *Steps* tab: the `hive_form_steps` form, whose `steps` property
`WizardFieldMetadataVisitor` turns into nested Sulu `block` fields (steps → fields → row fields and choice
options). It works, but long forms become a tall stack of collapsed blocks: no overview, no drag between steps,
no field palette, and every setting of every type in one block form. 1.0 replaces that editor with a visual builder.

The constraints come from the 1.0 requirements and earlier ADRs:

- Existing forms must open and save in the builder without any change in stored definition or runtime behaviour,
  including configuration the admin does not know (custom field types, extension keys).
- No schema change, no new required configuration, no separate frontend application, no extra host build step.
- The admin save path already exists and is secured: `PUT /admin/api/hive/forms/{id}` (`hive_forms_update`) maps the
  body to `WizardFormAggregateInput`, sends `ModifyWizardFormMessage` over `sulu_message_bus`
  ([ADR 003](003-admin-writes-via-sulu-message-bus.md)), and `FormStructureSynchronizer` and
  `WizardDefinitionValidator` keep the definition valid, answering 422 when it is not.
- Field types declare their admin settings in `getSuluProperties()`; `FieldMetadataFactory` turns them, plus the
  common fields (width, name, label, required, mail flags), VAT and prefill fields, into Sulu form metadata. Custom
  field types get an admin form this way without JavaScript ([ADR 008](008-extension-model.md)).
- Admin code is a Sulu admin package of plain JavaScript without JSX ([ADR 013](013-frontend-assets-per-context.md)).
- A form has one language ([ADR 001](001-one-language-per-form.md)).

## Decision

1. **A field type, not a view.** The builder is a Sulu form field type `fw_steps_builder`, a React component in
   `assets/admin/form/builder/` registered by `registerForm()` like `fw_condition`. It edits the same `steps`
   value of the same `hive_form_steps` form. The form view, toolbar (*Save*), dirty state, permission checks, PUT
   endpoint, `WizardFormAggregateInput`, message, synchronizer and validator stay as they are. There is no new
   endpoint for saving and no schema change.

2. **The value is the block editor's value.** The builder reads and writes the exact `steps` structure the block
   editor produces: a list of steps (`id`, `title`, `stepInstruction`, `conditions`, `fields`), each field with
   `id`, `type`, `name`, `label`, `width`, `required`, `includeInAdminMail`, `includeInCustomerMail`,
   `conditions` and its type-specific config keys at the same level. Both editors can open what the other saved.

3. **Settings come from the existing metadata.** With the builder on, `WizardFieldMetadataVisitor` declares
   `steps` as `fw_steps_builder` and passes, as its Sulu `types` (the step type with the nested `fields` types,
   which Sulu hands to every field component), the per-type form metadata that
   `FieldMetadataFactory::createFromHandler()` already builds (including the condition fields from
   `ConditionFieldMetadataFactory`). The settings panel renders that metadata with Sulu's own form field
   components. A custom field type that implements `getSuluProperties()` is fully editable without builder code.
   Builder-only presentation data (icon, category) comes from an optional interface, so handlers without it keep
   working.

4. **Unknown keys pass through.** The builder changes only the keys the editor edits. Every other key on a step,
   field, row field or option, known to the metadata or not, is carried through unchanged, in its original order.
   The builder never regenerates uuids, never renames a field and never normalises values it did not edit. On the
   server this already holds: `WizardFieldDenormalizer` collects non-base keys into `rawConfig`, which becomes the
   field `config`, and `WizardStepFieldResource` spreads `config` back onto the field on read.

5. **State logic outside React.** Loading, editing and saving the value, moving steps and fields, and computing
   condition sources live in plain ES modules under `assets/admin/form/builder/` with node tests in `tests/js`.
   React components only render state and dispatch actions. Conditions reuse `ConditionBuilder`,
   `conditionSources.js` and `ConditionBlockPreviewTransformer`; there is no new condition format
   ([ADR 011](011-one-condition-evaluator.md)).

6. **The block editor stays available.** Optional configuration `yiggle_form_wizard.admin.form_editor` with the
   values `blocks` and `builder` picks the editor. The default is `blocks` until every row of the
   [builder parity matrix](../developer/builder-parity.md) is done; then the default becomes `builder` and `blocks`
   is deprecated, with removal not before 2.0. A host never has to set the option.

7. **Upgrade support for 1.0.** 1.0 upgrades directly from every 0.5.x release. A 0.4.2 install upgrades to 1.0
   in one run: the 0.5 migrations in `migrations/` run first in the same `doctrine:migrations:migrate`. Releases
   older than 0.4.2 upgrade to 0.4.2 first. Both supported paths are tested against a real database dump.

8. **One language per form stays.** The builder has no locale switcher; it edits the form in its own language
   ([ADR 001](001-one-language-per-form.md)).

```mermaid
flowchart LR
    Visitor[WizardFieldMetadataVisitor] -->|form_editor: builder| Builder[fw_steps_builder]
    Visitor -->|form_editor: blocks| Blocks[Sulu block editor]
    Factory[FieldMetadataFactory] -->|per-type metadata| Builder
    Factory --> Blocks
    Builder -->|same steps value| Save[Sulu form view: Save]
    Blocks -->|same steps value| Save
    Save -->|PUT hive_forms_update| Input[WizardFormAggregateInput]
    Input --> Message[ModifyWizardFormMessage]
    Message --> Sync[FormStructureSynchronizer]
```

## Consequences

*Positive.* Existing forms, submissions, mail variables, prefill links and webhooks keep working because nothing
below the admin value changes. Security, validation, activity logging and trash stay in one place. Custom field
types get the builder for free. Hosts upgrade by rebuilding the Sulu admin, as for any admin change. The block
editor is a fallback while the builder matures.

*Negative.* Two editors are maintained until 2.0, and every change to the `steps` value has to work in both. The
builder depends on Sulu's admin form components and metadata format, so a Sulu admin major can force builder
changes. The metadata for every field type is sent with the form, which grows with the number of registered types.
Without JSX the builder components are verbose. To link a rejected save (422) to a step or field, the builder wraps the
form store's `save` and reads the rejection body; Sulu's form view keeps handling the result as before. Editors only see the builder by default once parity is reached.

## Alternatives considered

- **A separate builder view with its own endpoint and payload.** Rejected: it duplicates save, dirty state,
  permissions, activity and the 422 handling, and adds an admin API contract to keep compatible.
- **A new definition format or tables for the builder.** Rejected: needs migrations and a conversion of every
  existing form, against the requirement that upgrades change no data.
- **Hand-written settings forms per field type.** Rejected: custom field types would need their own JavaScript
  and an admin rebuild in the host, breaking [ADR 008](008-extension-model.md).
- **An existing form-builder library (form.io, SurveyJS, react-form-builder).** Rejected: its own data model and
  design system, extra npm dependencies in the host admin build, and no notion of Sulu metadata or our conditions.
- **Replace the block editor without a switch.** Rejected: no fallback while the builder reaches parity, and a
  regression would leave editors without a working editor.
- **A locale switcher in the builder.** Rejected by [ADR 001](001-one-language-per-form.md); a translated form is a
  copy of the form.

## Affected contexts

`Form`: `Infrastructure/Sulu/Metadata` (visitor and factory), `Domain/FieldType` (optional presentation
interface), `config/definition.php` (`admin.form_editor`) and the admin package `assets/admin/form/`.
`Submission`: the core field type handlers, for the presentation interface only.

## Enforcement

- A round-trip test loads representative forms (every core field type, conditions, repeatable groups, dependent
  options, prices, a custom field type with unknown config keys), sends the admin GET body back unchanged with PUT
  and asserts that the stored definition and `ConditionEvaluator` and `PriceCalculator` results are identical. Its
  JS counterpart in `tests/js` asserts that the builder's load → save returns the same JSON. Both run in
  `composer qa` for both values of `admin.form_editor`.
- Node tests in `tests/js` cover the builder state modules, including that moving or renaming never changes a uuid
  or name.
- [`builder-parity.md`](../developer/builder-parity.md) lists every capability of the block editor; the default
  only flips to `builder` when every row is done, checked in code review because parity with a UI is not
  machine-checkable.
- `PublicApiTest` keeps the new optional interface `@api` and its implementations `@internal`.
- `MySqlMigrationTest` covers the 0.5 → 1.0 and 0.4.2 → 1.0 upgrade paths.
