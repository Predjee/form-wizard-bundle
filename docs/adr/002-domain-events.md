# ADR 002: Publish lifecycle facts as synchronous domain events in `<Context>/Domain/Event`

## Status

Accepted (2026-11-25)

## Context

Hosts react to what happens to a submission: push it to a CRM, record a discount use, log a failed payment start. The
bundle needs the same hooks internally (webhooks, discount usage). In v0.4.2 all events sat in one `Application\Event`
folder behind a bundle-specific `EventBusInterface`. After the move to bounded contexts they ended up in two layers:
`Submission\Application\Event` and `Commerce\Domain\Event`. One of them, `WizardCompletedEvent`, was never dispatched,
neither in v0.4.2 nor now.

An event is a fact about the domain, carried by domain objects (`WizardFormInterface`, `WizardSubmissionInterface`,
`SubmissionPayment`). Sulu keeps its domain events in `<Context>/Domain/Event` as well. Listeners in other contexts
and in host code need one predictable place and one stable contract.

Work that must not block the request (mails, webhooks) already goes through Messenger messages. Events and messages
must not blur: an event says what happened; a message asks for work.

## Decision

1. **Location.** Every event lives in `<Context>/Domain/Event` of the context that owns the fact. Today:
   - `Submission\Domain\Event\WizardSubmissionCreatedEvent`
   - `Submission\Domain\Event\WizardSubmissionCompletedEvent`
   - `Commerce\Domain\Event\WizardPaymentInitiatedEvent`
   - `Commerce\Domain\Event\WizardPaymentFailedEvent`
2. **Shape.** An event is a `final readonly` class named `Wizard<Subject><PastTense>Event`, with public promoted
   properties and no parent class. It carries the domain objects involved, not ids, so listeners do not reload them.
   It has no behaviour and no dependency on Symfony.
3. **Dispatch.** Application services dispatch events through Symfony's `EventDispatcherInterface`, synchronously, after
   the state they describe is saved. The bundle has no event bus abstraction of its own.
4. **Async work.** A listener that needs slow or failure-prone work (HTTP, mail) dispatches a Messenger message, as
   `Webhook\Application\EventListener\WebhookTrigger` does with `SendWebhook`. Events are never routed to a transport.
5. **Public API.** Every event is `@api`: its class name, namespace and properties follow the backward compatibility
   promise. A new property is added at the end with a default; removing or renaming one is a breaking change. An event
   nobody dispatches is removed, not kept "for later".

```mermaid
sequenceDiagram
    participant S as Application service
    participant DB as Doctrine
    participant D as EventDispatcher
    participant L as Listener (bundle or host)
    participant B as Messenger bus
    S->>DB: save submission / payment
    S->>D: dispatch(WizardSubmissionCompletedEvent)
    D->>L: __invoke(event)
    L-->>B: dispatch(SendWebhook) for slow work
    S->>B: dispatch(ProcessSubmission)
```

## Consequences

*Positive*

- Hosts find every event in one kind of folder and can rely on its payload across minor releases.
- Listeners get loaded entities, so most need no repository.
- deptrac keeps events free of framework code, because the `Domain` layer may not use it.

*Negative*

- A listener runs inside the request (or the payment webhook) and an exception breaks it. The docs tell hosts to
  defer slow work to Messenger.
- Events carry mutable entities. A listener that changes them and saves causes side effects the bundle does not
  expect; this is documented, not prevented.
- The v0.4.2 namespaces are not aliased. Listeners change their `use` statement once, as listed in `UPGRADE.md`.

## Alternatives considered

- **Keep events in `Application\Event`:** they would depend on nothing from that layer, and Sulu and most DDD code put
  them in the domain. Two locations is what this ADR removes.
- **Recorded events on the aggregate, dispatched on flush (Doctrine listener):** cleaner domain, but needs an event
  recorder on every entity and changes timing to "after flush", which hides ordering against `ProcessSubmission`. Not
  worth it for four events.
- **Dispatch events on the Messenger bus:** makes every listener async and needs transport routing in every host.
  Hosts that want async already get it by dispatching a message from their listener.
- **Class aliases for the v0.4.2 namespaces:** 0.5.0 moves every class; aliasing only the events would be inconsistent
  and the change for a listener is a single `use` line.

## Affected contexts

`Submission` and `Commerce` (Domain/Event, and the Application services that dispatch), `Webhook` (listener).

## Enforcement

- `tests/Unit/Shared/DomainEventsTest.php` fails when a folder named `Event` exists outside `<Context>/Domain/`, or
  when an event there is not `final readonly`, extends a class, is not `@api` or is not named `*Event`.
- `deptrac.php` keeps the `Domain` layer free of framework code, so an event cannot extend a Symfony event.
- "Dispatched after save" and "removed when unused" are checked in code review: no tool sees dispatch order or dead
  public classes reliably.
