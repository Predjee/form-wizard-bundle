# ADR 035: Let aggregates change through intention methods that guard their invariants

## Status

Accepted (2026-12-10); point 4 superseded by [ADR 037](037-definition-warnings-outside-the-aggregate.md). Carries out points 6 and 7 (first half) of [ADR 030](030-target-architecture-before-1-0.md)
as its step 6.

## Context

The entities were open bags of state: `Submission` had eight public setters, `Form`, `Step`, `StepField` and
`Field` more than thirty, the discount entities sixteen. Any service could set a completed submission's answers, move
a cancelled one back to awaiting payment, or give it a negative total; the rules lived in the services that happened
to call the setters. Hosts could also replace the form and submission models, so the bundle could not rely on its own
entities.

## Decision

1. **Final entities.** Every entity is `final` and `@internal`. Hosts keep own data in entities of their own, keyed by
   uuid. Doctrine loads the final entities as native lazy objects.
2. **Intention methods, no setters.** An aggregate changes through methods named after what happens, and each guards
   its rule. `Submission` is created for its form (`new Submission($form)`) and offers `recordAnswers()`, `price()`
   and `returnTo()` only while it is open, `awaitPayment()` and `complete()` through the transitions
   `SubmissionStatus::canTransitionTo()` allows, plus `markHandled()`, `markUnhandled()`, `writeNote()` and
   `anonymize()`. A broken rule throws a `\DomainException`. `Form` keeps its kind from creation
   (`new Form($uuid, $kind)`) and changes through `rename()`, `publish()`, `unpublish()`, `requireCaptcha()`,
   `keepSubmissionsFor()`, `changeLocale()`, `connectWebhooks()`, `showSummaryAfterSending()`,
   `changeMailSettings()`, `changeAvailability()`, `changeCompletionMessages()`, `renderAs()`, `addStep()` and
   `removeStep()`; `Step` through `retitle()`, `placeAt()`, `instruct()` and `showWhen()`, with its kind step fixed at
   creation; `StepField` through `placeAt()`, `makeRequired()`, `resize()`, `includeInAdminMail()`,
   `includeInCustomerMail()`, `chargeBasePrice()`, `showWhen()` and `moveTo()`; `Field` through `rename()`,
   `relabel()`, `changeType()` and `configure()`. The no-op `setEnabled()` is gone; its column stays until a
   release removes it with a migration.
3. **Read interfaces.** `FormInterface` and `SubmissionInterface` stay `@api` for reading; the intention methods on
   them are `@internal`.
4. **The definition check stays a service for now.** `FormDefinitionValidator` still checks conditions, receivers
   and prices across the whole form after a save; moving those rules into the aggregate's methods is the next step.

## Consequences

*Positive.* The rules of a submission's life live in one class and are checked by unit tests of that class; a
service cannot put a submission into a state the domain does not know.

*Negative.* Tests and fixtures build entities through the same methods as production code, which takes more lines
than setters did; `tests/Support` holds builders for the common cases.

## Alternatives considered

- **Keep setters and validate in services.** The rules stay scattered and a new caller can skip them.
- **A `cancel()` method for submissions.** No code cancels a submission today; the status exists in stored data
  only, so the method would be speculative.

## Affected contexts

`Form`, `Submission`, `Discount`, `Payment`, `Ordering` (their entities and the services that change them).

## Enforcement

- `tests/Unit/Submission/Domain/Model/SubmissionTest.php`: the transitions and the closed answers.
- `tests/Unit/Shared/PublicApiTest.php`: no `@api` signature names an entity class.
- Code review: no public method named `set*` on an entity.
