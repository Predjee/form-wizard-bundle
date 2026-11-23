# ADR 009 — Server-side condition enforcement

## Status

Accepted.

## Context

Browser visibility cannot protect required validation, submitted values or prices. Answers
from later steps can also become invisible when an earlier answer changes. Stored historical
submissions and arbitrary callers of the pricing, email and export services need the same
protection as the public form.

## Decision

All consumers use `ConditionEvaluatorInterface` and its `VisibilityMap`. The map can filter
submitted data while preserving empty step arrays. Hidden and unknown values are removed;
visible values are left unchanged.

`DynamicWizardStepType` evaluates visibility in `PRE_SUBMIT` using saved wizard answers plus
the entire current submitted step. It applies the child fields' reverse transformers and
trimming to source answers before evaluation, so conditions see the model values Symfony
will validate. Hidden children are re-added unmapped and without constraints, and their raw
values are discarded, so they stay rendered for the browser (see ADR 010). A `SUBMIT` listener also removes corresponding model values left over
from the initial form data.

Session storage replaces explicitly submitted steps even when empty, while continuing to
preserve unvisited steps during flow navigation. Receipt-preview merging similarly replaces
the submitted step instead of retaining omitted checkbox values from its saved version.

Submission creation filters every step again before calculating prices, persisting data or
emitting `WizardSubmissionCreatedEvent`. This protects callers outside the HTTP flow and
removes stale answers when a source changed. Filtering does not mutate the input DTO.

Pricing checks visibility before field and base-price calculations. The wizard-level fixed
amount is unconditional. Email maps only visible fields and resolves customer recipients
from visible data. CSV retains its headers and emits empty cells for hidden fields,
including repeatable-group columns; hidden groups cannot create extra CSV rows.

## Consequences

Existing null conditions preserve existing behavior. Configured conditions now affect
server validation, storage, pricing, mail and export without requiring JavaScript. Runtime
field filtering does not implement live browser updates or navigation step skipping; these
were added later on top of the same evaluator. Historical submissions are evaluated against the current
wizard rules when exported or notified, and their stored data is not rewritten.
