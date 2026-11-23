# ADR 008 — Shared condition evaluation

## Status

Accepted.

## Context

Form visibility, pricing, notifications and exports need one interpretation of conditional
fields. Editor labels can change, submitted hidden values cannot be trusted, and sources
can be deleted or moved after a rule is configured.

## Decision

Public immutable condition objects live in `Domain/Model/Condition`. A field reference
contains a step UUID and field name. A condition set contains one flat list of rules with
`all` or `any` matching; nested groups are rejected. `ConditionEvaluatorInterface` is the
public evaluation contract. Its application-layer implementation does not depend on an
HTTP request, Doctrine, a rendering engine or JavaScript.

Conditions are stored as nullable JSON on steps and step-field placements, not on the
reusable field configuration. Entity accessors translate between JSON arrays and condition
objects. Null means unconditional visibility. Existing rows remain unconditional.

Visibility is calculated in step and field position order. Only earlier visible fields
contribute source answers. Missing, later, self-referencing, cyclic or hidden sources make
the entire referring condition set unsatisfied, including an `any` group. This deliberately
fails closed rather than trusting stale or forged answers. A known visible source without
an answer contributes null, so an empty or unchecked rule can still match. Step conditions
also gate their fields. Unknown entries in the resulting visibility map are invisible.

Standalone `isSatisfied()` uses answers keyed by step UUID and field name. Callers must
include a null value for a known unanswered source; an absent key means a missing source.
`all` over an empty rule list is true; `any` over an empty list is false.

Scalar comparisons use stable string representations instead of PHP's loose equality.
Integer and string option IDs therefore agree, while leading zeros remain significant.
For a multi-select answer, `Is` means membership; membership-set operators use intersection.
Numeric comparisons accept finite numbers and numeric strings only. Checkbox operators
recognize explicit checked and unchecked values instead of PHP truthiness. Dates represented
by `DateTimeInterface` normalize to `Y-m-d` for equality.

Field handlers declare supported condition operators, with a text-oriented base default.
Numeric, choice, checkbox and repeatable-group handlers refine this list. Consumers that
validate editor configuration must use this declaration together with source ordering and
available option values.

## Consequences

Host applications must add two nullable JSON columns and custom step/step-field models must
implement typed condition accessors. Custom field handlers that implement the interface
directly must declare supported operators; subclasses inherit a default.

This decision introduced the model, storage and evaluation API. The server-side consumers
are connected as described in [ADR 009](009-server-side-condition-enforcement.md); browser
rendering and admin rule editing follow in [ADR 010](010-client-side-condition-rendering.md)
and [ADR 011](011-admin-condition-builder.md).
