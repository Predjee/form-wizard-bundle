# ADR 037: Keep definition warnings outside the aggregate and price checks in Pricing

## Status

Accepted (2026-12-10). Supersedes point 4 of [ADR 035](035-aggregates-guard-their-invariants.md).

## Context

ADR 035 left `FormDefinitionValidator` as a service that checks conditions, mail receivers and prices across the whole
form, and named moving those rules into the aggregate's methods as the next step. A closer look shows what the
validator reports:

- **Unfinished work, not broken invariants.** A step without fields, a field without a label, a rule pointing to a
  field the editor just removed, a required field whose rules contradict, a second field with the same role, the mail
  to us without receivers. The builder shows the same list (`definitionProblems.js`) as warnings and saves anyway, so
  an editor can work in several sessions. A method that refused these would stop the editor from saving a draft.
- **States the form cannot prevent.** A field type or option source a host removed, receivers changed on another
  settings screen than the steps.
- **Old answers rebuild through the same methods.** `FormDefinition::asForm()` builds a form from a submission's
  snapshot through `rename()`, `configure()` and `showWhen()`. A rule added to those methods would make a stored
  snapshot that breaks it unreadable, while the snapshot is history that must always be shown.
- **Prices in the core.** The validator parsed prices of fields, options and row fields, a money concept in a core
  context.

## Decision

1. **Rules that are always true live in the model; warnings do not.** A method on `Form`, `Step`, `StepField` or
   `Field` throws a `\DomainException` only for a state the bundle can never handle, and only where no stored
   definition can already hold it. Everything the editor may leave unfinished stays a warning from
   `FormDefinitionValidator` (`Form\Application\Validation`), shown in the builder, on the form overview and by
   `yiggle:hive:validate`.
2. **Rules on a value object move to it.** Whether "all" rules contradict each other is
   `ConditionSet::contradicts()`; which operators exclude each other is `ConditionOperator::isOppositeOf()`.
3. **Each context checks its own part.** Other contexts add warnings through `FormDefinitionCheckInterface` (tag
   `yiggle_hive.definition_check`). `Pricing\Application\Validation\FieldPriceCheck` checks the prices of fields,
   options, row fields and base prices; `Payment` checks the fixed amount and the provider. Both read amounts as typed
   in the admin with `Shared\Application\Money\PriceValueProblems`. Without the money contexts no price is checked.

## Consequences

*Positive.* The core validator names no price; a field price part a host adds can bring its own check. The builder
keeps saving drafts, and every stored submission stays readable.

*Negative.* The form overview's "problems in the steps" count no longer includes prices that cannot be charged; the
`yiggle:hive:validate` command still lists them. Rules stay in two places, the validator and `definitionProblems.js`.

## Alternatives considered

- **Refuse every problem in the aggregate (ADR 035 point 4).** Blocks saving drafts and makes snapshots that break a
  new rule unreadable.
- **A separate restore path for snapshots, so new invariants can be added.** Worth it once a rule exists that must
  hold always and that a stored definition can break; today none does.

## Affected contexts

`Form` (`Domain\Condition`, `Application\Validation`), `Pricing` and `Payment` (`Application\Validation`), `Shared`
(`Application\Money`).

## Enforcement

- `composer deptrac`: `Form` cannot use `Pricing`, so a price check cannot return to the core.
- `tests/Unit/Form/Domain/Condition/ConditionSetTest.php` and
  `tests/Unit/Pricing/Application/Validation/FieldPriceCheckTest.php`.
- Code review: a new `\DomainException` on a form entity says why no stored definition can break it.
