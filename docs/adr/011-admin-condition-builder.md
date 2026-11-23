# ADR 011: Admin condition builder

## Status
Accepted

## Context
Editors are not technical, so visibility rules must be built from choices, not from operators or JSON.
Rules reference fields by step id and field name, but new steps only received an id on save.

## Decision
- A custom Sulu field type `fw_condition` is added to every top-level field type and to the step type.
  It reads the live form through `formInspector`, so unsaved steps and fields are offered as sources.
- Only earlier fields are offered. Operators and value kinds per field type come from the server
  (`field_types` schema option, built from `getSupportedConditionOperators()` and the Symfony type),
  so custom field types work without admin code.
- A hidden `fw_uuid` field gives new steps a UUID in the browser and replaces duplicated ids. The updater
  accepts it but rejects ids that belong to another wizard.
- `conditions` is kept out of the field config. A rule set without rules is stored as `null` ("always show");
  anything `ConditionSet::fromArray()` rejects returns HTTP 422 naming the field or step.
- Warnings (deleted field, deleted option, can never match) are shown in the builder only; the runtime
  already treats unknown sources as "not satisfied".
- The admin JavaScript avoids JSX because Sulu only transpiles `sulu-*-bundle` packages in `node_modules`.

## Consequences
- Renaming a field's technical name breaks rules that use it; the builder shows a warning on those rules.
- Fields inside repeatable group rows had no condition builder at first; it was added later.
