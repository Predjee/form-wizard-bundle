# ADR 043: Use a Symfony component where it solves a generic problem without taking rules out of the model

## Status

Accepted (2026-12-14).

## Context

The bundle already builds on Symfony for infrastructure: Messenger moves work between requests, Lock serialises
the rate limiters, Clock gives every rule its *now*, Scheduler runs recurring work through
`YiggleHiveScheduleProvider`, and Validator, Form and Serializer handle input and output. Its state rules are its own
code: `PaymentStatus::canTransitionTo()`, `SubmissionStatus::canTransitionTo()`, `OrderState`, `RefundStatus`, and the
methods on `Order` that change its state (`Order::followPayment()`, `Order::receivePayment()`,
`Order::followRefunds()`).

There is no written rule for when a Symfony component replaces own code, so the question comes back case by case. The
latest case was Symfony Workflow for payment, order and refund states. The money contexts freeze in 0.7, and the shop
(0.9) and CRM (0.10) will bring new processes with states, so the criteria have to be settled now.

## Decision

1. **A Symfony component replaces own code when all three hold:**
   1. it solves a generic problem that is not about the domain: transport, retry, locking, rate limiting,
      scheduling, serialisation;
   2. it leaves the domain rules in the entity or value object that owns them: no rules in guard listeners, event
      subscribers or configuration next to an anemic model;
   3. it fits the model conventions: no public setters, `final readonly` where possible, enums that carry their
      rules, `@internal` mutators behind read-only `@api` contracts.

   It adds a new Composer dependency only when it replaces more than it costs a host in hosting requirements and
   configuration.
2. **Symfony Workflow is not used for `PaymentStatus`, `OrderState`, `RefundStatus` or `SubmissionStatus`:**
   - their transitions depend on data beyond the current state: the latest attempt (`Order::followPayment()`), the
     payment the order keeps (`Order::keeps()`), a cancelled registration;
   - concurrent webhooks and return pages are serialised by `SubmissionPaymentStoreInterface::claimTransition()`, a
     conditional update in the database that Workflow does not provide;
   - Workflow's marking store needs a setter or a writable property, which these entities do not have;
   - the domain events (`SubmissionCompletedEvent`, `OrderPaidEvent`) already say what happened, so Workflow's
     events would add a second, weaker channel.
3. **Symfony Workflow is considered first for processes an editor or host configures**, such as CRM pipeline stages
   (0.10) and possibly order fulfilment (0.9). There, states and transitions are configuration, which is what Workflow
   is for. The definition ticket of such a process records the choice.

## Consequences

- Infrastructure problems get a Symfony component instead of own code, so less code to maintain and fewer edge cases
  to rediscover.
- State rules stay testable as plain unit tests on the entity and the enum, without a container.
- A contributor who proposes a component has three questions to answer. The proposal is judged on those, not on taste.
- The state machines stay hand-written. A new state on `PaymentStatus` or `OrderState` means changing the enum and
  the entity, not a configuration file.

## Alternatives considered

- **Symfony Workflow for every state machine:** moves rules that depend on more than the current state into guard
  listeners, needs a setter on every entity it marks, and still leaves concurrency to `claimTransition()`. The model
  would get anemic without gaining anything.
- **Never replace own code with a Symfony component:** keeps us rewriting retry, locking and scheduling, which
  Symfony already solves better and hosts already know how to configure.

## Affected contexts

All contexts. In particular the Domain layers of `Submission`, `Payment` and `Ordering`, which own the state rules
named above, and the future `Shop` and CRM contexts, whose configurable processes are where Workflow comes in.

## Enforcement

Code review: whether a rule belongs to the domain or to a generic problem is a judgement no tool can make.
`composer deps` fails on a dependency the code does not use, and the model conventions in criterion 3 are already
enforced by `PublicApiTest` and PHPStan.
