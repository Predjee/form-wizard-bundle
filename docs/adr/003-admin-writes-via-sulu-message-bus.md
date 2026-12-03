# ADR 003: Send admin writes as messages over `sulu_message_bus`

## Status

Accepted (2026-11-27)

## Context

Sulu 3's own admin packages (snippets, pages, articles, custom URLs) never write from the controller. The controller
builds a `Create<X>Message`, `Modify<X>Message` or `Remove<X>Message`, wraps it in an `Envelope` with
`EnableFlushStamp` and dispatches it on `sulu_message_bus`. That bus, registered by `sulu/messenger`, has three
middlewares: `UnpackExceptionMiddleware` rethrows the handler's own exception instead of `HandlerFailedException`,
`LockMiddleware` and `DoctrineFlushMiddleware`, which flushes the unit of work once after the root message was
handled, and only when the envelope carries `EnableFlushStamp`.

Until 0.5.0 the bundle's admin controllers wrote themselves: `WizardFormAdminController` called
`WizardFormAggregateUpdater` and `WizardFormRepositoryInterface::save()`, `DiscountCodeAdminController` validated the
request and called `DiscountCodeRepositoryInterface::save()`. Every repository write flushed on its own. That has
three costs:

- the write logic (including discount code validation) sat in the UserInterface layer;
- there is no single place to hook into a write: Sulu's trash and activity log (FW-821) and reference tracking
  (FW-822) both need one;
- a write that touches several repositories (a form plus the payment settings other contexts attach to it) could be
  flushed halfway.

The website side already dispatches `Submission\Application\Message\CompleteWizard` on the bus.

## Decision

1. **Messages.** Every admin write is a message with one synchronous handler:

   | Message | Handler returns |
   |---------|-----------------|
   | `Form\Application\Admin\Message\CreateWizardFormMessage` | the new `WizardFormInterface` |
   | `Form\Application\Admin\Message\ModifyWizardFormMessage` | the changed `WizardFormInterface` |
   | `Form\Application\Admin\Message\RemoveWizardFormMessage` | nothing; an unknown form is a no-op |
   | `Commerce\Application\Admin\Message\CreateDiscountCodeMessage` | the new `DiscountCode` |
   | `Commerce\Application\Admin\Message\ModifyDiscountCodeMessage` | the changed `DiscountCode` |
   | `Commerce\Application\Admin\Message\RemoveDiscountCodeMessage` | nothing |
   | `Submission\Application\Admin\Message\ModifySubmissionMessage` | the changed `WizardSubmissionInterface` |
   | `Submission\Application\Admin\Message\RemoveSubmissionMessage` | nothing; the uploaded files are deleted after the flush |

   Messages carry identifiers and the admin input, never entities. Form messages carry no locale: a form has one
   language ([ADR 001](001-one-language-per-form.md)).
2. **Handlers** live in `<Context>/Application/Admin/MessageHandler`, are bound with
   `#[AsMessageHandler(bus: 'sulu_message_bus')]` and are only registered when `enable_sulu` is on, because the bus
   only exists with Sulu. They never flush. Missing targets throw `WizardFormNotFound` / `DiscountCodeNotFound` /
   `SubmissionNotFound`;
   invalid input throws `InvalidWizardDefinition` / `InvalidDiscountCode` (the message is an `admin` translation key).
3. **Controllers** only build the message, dispatch it through `HandleTrait` in an `Envelope` with `EnableFlushStamp`,
   and map the exceptions to 404, 400 or 422. They inject the bus explicitly
   (`#[Autowire(service: 'sulu_message_bus')]`), so a host that changes `framework.messenger.default_bus` does not
   lose the flush middleware.
4. **Repositories** do not flush in the write paths the handlers use: `WizardFormRepositoryInterface::add()` and
   `remove()`, `DiscountCodeRepositoryInterface::add()` and `remove()` and `WizardSubmissionRepositoryInterface::remove()`
   only register the change.
   `WizardFormRepositoryInterface::save()` keeps flushing for host scripts and console commands, as in 0.4.2.

```mermaid
sequenceDiagram
    participant C as Admin controller
    participant B as sulu_message_bus
    participant H as Handler
    participant R as Repository
    C->>B: Envelope(Modify…Message, EnableFlushStamp)
    B->>H: __invoke(message)
    H->>R: find / add / remove (no flush)
    H-->>B: entity or nothing
    B->>B: DoctrineFlushMiddleware flushes once
    B-->>C: HandledStamp result
```

## Consequences

*Positive*

- One write path per resource; trash, activity and reference tracking (FW-821, FW-822) hook into the handlers or a
  middleware instead of every controller.
- A whole admin save is flushed once, after every context's section has run, or not at all.
- Validation and write rules are in the Application layer and testable without HTTP.

*Negative*

- Admin writes need `sulu/messenger`. That is already a dependency of `sulu/sulu`, and the admin only exists with Sulu.
- Code calling `WizardFormRepositoryInterface::remove()` outside the bus must flush itself. The method is new in
  0.5.0, so no released caller relies on the old behaviour.
- The messages are `@internal`; hosts change forms through the repositories and models
  ([ADR 005](005-public-api-boundary.md)).

## Alternatives considered

- **Keep the application services (`WizardFormAggregateUpdater`) called from the controllers.** That leaves no hook
  for Sulu's trash and activity integration and keeps flushes scattered over the repositories.
- **Dispatch on the default bus and flush in the handlers.** That diverges from Sulu and nests flushes when one
  handler dispatches another message. A host with a different default bus would also skip Sulu's middleware.
- **Send the messages asynchronously.** The admin needs the saved entity in the response, so the handlers must run
  synchronously.

## Affected contexts

`Form`, `Commerce` and `Submission`: the Application layer (`Admin/Message`, `Admin/MessageHandler`), the admin controllers in
UserInterface and the Doctrine repositories in Infrastructure.

## Enforcement

`tests/Functional/Shared/AdminWriteMessagesFunctionalTest` creates, modifies and removes a form and a discount code,
and modifies and removes a submission, over the admin API and reads them back after clearing the entity manager, so a controller without `EnableFlushStamp`
or a handler on the wrong bus fails. That a controller does not call a repository write itself is checked in code
review: deptrac cannot tell a read from a write on the same repository interface.
