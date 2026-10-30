# ADR 010: Client-side condition rendering

## Status
Accepted

## Context
Visitors expect a conditional field to appear as soon as they pick the answer it depends on.
The server already decides visibility for validation, storage, pricing, mail and export (ADR 009),
but a field that is missing from the page cannot be revealed without a round trip.

## Decision
- Every field of the current step is rendered. Hidden fields get the `hidden` attribute and, while
  hidden, are unmapped and unvalidated on the server.
- Each field row carries `data-yw-condition-step` and `data-yw-condition-name`; conditional rows also
  carry `data-yw-condition` with the condition set and the visible answers from other steps that its
  rules reference (`external`). No other answers are exposed.
- The `condition` Stimulus controller evaluates rows in position order with `condition_rules.js`,
  a port of `ConditionEvaluator`, and toggles `hidden` plus `disabled` on the row's inputs so hidden
  values are never posted. It restores only inputs it disabled itself.
- `tests/Fixtures/condition-cases.json` is executed by both PHPUnit and `node --test`, so the PHP and
  JavaScript evaluators cannot drift apart unnoticed.
- Values the evaluator cannot compare are encoded as an object marker that never matches.

## Consequences
- Pages using conditional fields need the `condition` controller registered; without it, fields that
  are hidden on page load stay hidden. The server remains authoritative either way.
- Conditions on fields inside a repeatable group row are not supported yet; group fields themselves
  can be conditional and can be used as "is filled" / "is empty" sources.
