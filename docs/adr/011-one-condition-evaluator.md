# ADR 011: Evaluate visibility conditions with one evaluator on the server and a tested port in the browser

## Status

Accepted (2026-11-27)

## Context

Editors make steps, fields, rows of a repeatable group and single choice options depend on earlier answers, and
make mail receivers and extra mail texts conditional. The same rule is read in many places: the form that
renders and validates a step, the browser that hides fields while the visitor types, pricing, the stored
submission, mails, webhooks, export and the admin detail view.

If each of those interprets a rule on its own, they drift: a field hidden in the browser can still be required on
the server, a hidden priced option can still be charged, a hidden answer can still be mailed. The browser cannot
be trusted either, since a visitor can post anything.

## Decision

1. **One contract, one implementation.** `Form\Domain\Condition\ConditionEvaluatorInterface` (implemented by
   `Form\Application\Condition\ConditionEvaluator`) is the only code that evaluates a `ConditionSet` of
   `ConditionRule`s. `visibleFields()` returns a `VisibilityMap` for a whole form; `visibleRowFields()` and
   `hiddenOptionValues()` cover rows and options. Every consumer uses it: `DynamicWizardStepType`,
   `WizardRepeatableRowType`, `ConditionalFieldOptions`, `WizardRuntime`, `WizardSubmissionCreator`,
   `PriceCalculator`, `MailConditions`, `WebhookPayloadBuilder`, `SubmissionCsvExporter`,
   `SubmissionExportFilter` and `SubmissionDetailBuilder`.

2. **The server enforces, it never trusts the browser.** `DynamicWizardStepType` evaluates in `PRE_SUBMIT` with
   the saved answers plus the posted step: hidden fields stay rendered but are unmapped, unvalidated and their
   posted values dropped. `WizardSubmissionCreator` filters every step again with `VisibilityMap::filter()`
   before prices are calculated, the submission is stored and `WizardSubmissionCreatedEvent` is dispatched.
   Hidden fields add no price; mails, webhooks and export leave hidden answers out.

3. **The browser renders with a port of the evaluator.** Rows carry `data-yw-condition-step`,
   `data-yw-condition-name` and, when conditional, `data-yw-condition` with the rule and only the answers from
   other steps it references (`ConditionRowAttributes`). The `condition` Stimulus controller evaluates them with
   `assets/controllers/submission/condition_rules.js` and hides and disables hidden inputs, so they are not
   posted. This is presentation only; point 2 decides.

4. **The admin builds rules from the same model.** `assets/admin/form/ConditionBuilder.js` offers only earlier
   fields (`conditionSources.js`) and the operators the field type supports
   (`WizardFieldTypeHandlerInterface::getSupportedConditionOperators()`, read through `ConditionFieldTypes`). It
   previews with `assets/admin/shared/condition_rules.js`, a byte-identical copy of the website port, because
   Sulu installs `assets/admin` on its own. `WizardDefinitionValidator` rejects incomplete rules on save (HTTP
   422). A stored rule that can no longer be read never matches.

5. **One fixture keeps PHP and JavaScript equal.** `tests/Fixtures/condition-cases.json` is run by PHPUnit
   against `ConditionEvaluator` and by `node --test` against `condition_rules.js`.

```mermaid
flowchart LR
    Builder[ConditionBuilder.js] -->|stores| Set[ConditionSet]
    Validator[WizardDefinitionValidator] -->|422 on incomplete| Set
    Set --> Evaluator[ConditionEvaluator]
    Set --> Port[condition_rules.js]
    Cases[(condition-cases.json)] -.tests.-> Evaluator
    Cases -.tests.-> Port
    Port -->|hide and disable| Browser[condition controller]
    Evaluator -->|VisibilityMap| Step[DynamicWizardStepType]
    Evaluator -->|VisibilityMap| Creator[WizardSubmissionCreator]
    Evaluator --> Consumers[pricing, mails, webhooks, export, admin]
```

## Consequences

*Positive.* What the visitor sees, what is validated, charged, stored and mailed follow one rule set. A new
consumer gets correct visibility by asking the evaluator. Changing an operator is one PHP change, one JavaScript
change and one fixture case.

*Negative.* The evaluator exists twice (PHP and JavaScript) plus a copy for the admin; the fixture and the copy
test are what keep that honest. Hidden fields are still rendered, so the page carries their markup. Stored
submissions are read with the form's current rules, so changing a rule later changes what exports and resent
mails show.

## Alternatives considered

- **Evaluate only on the server, re-render the step on every change.** Rejected: a round trip per keystroke or
  choice, and it needs Turbo frames or Live Components in every host theme.
- **Evaluate only in the browser.** Rejected: a visitor can post hidden fields and skip required ones.
- **Generate the JavaScript from PHP.** Rejected: a code generator for about a hundred lines of rules costs more
  than a shared fixture.
- **Store visibility with the submission.** Rejected for now: it doubles the stored data and still needs the
  evaluator at submit time.

## Affected contexts

`Form` (domain model, evaluator, validator, admin builder), `Submission` (form types, runtime, creator, export,
admin detail), `Mail`, `Webhook`, `Commerce` (pricing).

## Enforcement

- `tests/Unit/Form/Application/Condition/SharedConditionCasesTest.php` and `tests/js/condition_rules.test.mjs`
  run `tests/Fixtures/condition-cases.json` (`composer test-js`).
- `tests/js/condition_rules_copy.test.mjs` fails when the admin copy differs from the website port.
- `tests/Functional/Submission/ConditionEnforcementFunctionalTest.php` and `RowConditionFunctionalTest.php`:
  hidden fields are not validated or stored.
- `tests/Unit/Form/Application/Condition/ConditionConsumersTest.php`: pricing, receipt preview, mail, export and
  completion respect visibility.
- That a new consumer uses `ConditionEvaluatorInterface` instead of reading rules itself is checked in code
  review; no tool can tell evaluation logic from other code that reads a `ConditionSet`.
