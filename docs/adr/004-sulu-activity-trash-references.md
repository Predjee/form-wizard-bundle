# ADR 004: Integrate forms with Sulu Activity, Trash and References

## Status

Accepted (2026-11-27). Activity (FW-821a) and Trash (FW-821b) are implemented; References follow in FW-822, adding
its class names to this record.

## Context

A form is the root of everything a host collects: its submissions, uploaded files, payments, sent mails and webhook
attempts all hang off it. Removing a form in the Sulu admin deletes all of that at once, with no way back, and the
change does not appear in Sulu's activity log, so nobody can tell who removed it or when.

Sulu 3 offers three integrations for exactly this, which its own resources (pages, snippets, media, tags) use:

- **ActivityBundle:** a `Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent` subclass handed to
  `DomainEventCollectorInterface::collect()` is stored as an activity after the next Doctrine flush.
- **TrashBundle:** `StoreTrashItemHandlerInterface`, `RestoreTrashItemHandlerInterface` and
  `RemoveTrashItemHandlerInterface`, keyed by resource key, put a resource in the trash, bring it back, and clean up
  when the trash item is removed for good.
- **ReferenceBundle:** shows where a resource is used (FW-822).

Admin writes already run as messages on `sulu_message_bus` and are flushed by Sulu's flush middleware (ADR 003), so
the handlers are the single place where every admin change to a form passes.

## Decision

1. **Activity.** The form admin message handlers collect one activity event per change:
   - `Form\Application\Admin\Activity\WizardFormCreatedActivityEvent` in `CreateWizardFormMessageHandler`,
   - `Form\Application\Admin\Activity\WizardFormModifiedActivityEvent` in `ModifyWizardFormMessageHandler`,
   - `Form\Application\Admin\Activity\WizardFormRemovedActivityEvent` in `RemoveWizardFormMessageHandler`.

   They extend `Form\Application\Admin\Activity\WizardFormActivityEvent`, which carries the form uuid and title (not
   the entity, so a removed form can still be described) and the raw admin payload. Resource key is
   `FormAdminKeys::RESOURCE_KEY` (`fw_forms`), security context `FormAdminPermissions::SECURITY_CONTEXT`. Sulu
   dispatches them after the flush; the handlers never dispatch themselves. The activity texts are the
   `sulu_activity.resource.fw_forms` and `sulu_activity.description.fw_forms.*` keys in `translations/admin.*.yaml`.
2. **These are not bundle domain events.** ADR 002 events are framework-free facts in `<Context>/Domain/Event` that
   hosts listen to. Activity events are Sulu admin integration: they extend a Sulu class, live next to the admin
   handlers in `Application/Admin/Activity`, are `@internal`, and are named `*ActivityEvent` so the two never mix.
3. **Trash keeps the data in place (FW-821b).** Removing a form in the admin marks it trashed instead of deleting it,
   and stores a Sulu trash item that holds only the form uuid. Submissions, files, payments and mails stay where they
   are. Restoring clears the mark. Removing the trash item for good runs today's hard delete, so
   `Submission\Infrastructure\Doctrine\RemoveFormSubmissionsListener` still removes submissions and files. Trashed forms
   are filtered out explicitly by the repository queries that serve the admin list, the website and the content
   selection; there is no global Doctrine filter.

   - `BaseWizardForm::$trashedAt` (`fw_forms.trashed_at`) with `moveToTrash()` / `restoreFromTrash()`.
   - `RemoveWizardFormMessageHandler` trashes the form and calls `TrashManagerInterface::store()`.
   - `Form\Infrastructure\Sulu\Trash\WizardFormTrashItemHandler` stores, restores (collecting
     `WizardFormRestoredActivityEvent`) and removes for good; its restore configuration opens the form's edit view.
   - `WizardFormRepositoryInterface`'s finders skip trashed forms; `findTrashedByUuid()` and
     `findAllIncludingTrashed()` (retention) reach them. The admin list filters on the hidden `trashedAt` list
     property.

```mermaid
sequenceDiagram
    participant C as Admin controller
    participant H as Message handler
    participant A as DomainEventCollector
    participant F as Sulu flush middleware
    participant L as Activity log
    C->>H: Create / Modify / Remove WizardForm message
    H->>H: change the form
    H->>A: collect(WizardForm*ActivityEvent)
    F->>F: flush
    F-->>A: postFlush
    A->>L: store activity
```

## Consequences

*Positive*

- Every admin change to a form shows in Sulu's activity log with user, time and title, in Dutch and English.
- Trash never copies submission data: the trash item stays small however many submissions a form has, files never
  move, and restoring works across schema changes because nothing was serialized.

*Negative*

- Activity payloads store the raw admin request, which for a large form is a large JSON blob per change. This is what
  Sulu does for its own resources.
- With Trash, every query that serves a form to the admin list, the website or content selection must exclude trashed
  forms; a new query that forgets it shows a trashed form. The finders exclude them by default, so only new queries
  outside them carry this risk.
- The test kernel does not load Sulu's ActivityBundle; it replaces `DomainEventCollectorInterface` with
  `Tests\Support\Shared\RecordingDomainEventCollector`.

## Alternatives considered

- **Activity events as bundle domain events (ADR 002) plus a listener that translates them:** two classes per change
  for a fact only the Sulu admin produces; hosts have no use for a "form modified in the admin" event today.
- **Collect activity in the controllers:** the controllers only build messages (ADR 003); the handler is the one place
  that knows the change happened.
- **Trash by serializing the form with all its submissions into the trash item, as Sulu does for tags and pages:**
  unbounded size (submissions, payments, mails, webhook attempts), uploaded files would have to move to a trash area,
  and every schema change would break restoring older trash items.
- **A Doctrine SQL filter that hides trashed forms everywhere:** the processing worker, retention and the final purge
  must still see them; turning a global filter off in those places is easier to get wrong than filtering the few
  queries that serve forms to people.

## Affected contexts

`Form` (`Application/Admin`, and for Trash the domain model and repository), `Submission` (hard delete on purge).

## Enforcement

`tests/Functional/Shared/AdminWriteMessagesFunctionalTest` asserts that create, modify and remove each collect the
matching activity event for `fw_forms`. `tests/Functional/Form/FormTrashFunctionalTest` runs the trash
round trip through Sulu's `TrashManager`: remove hides the form from every finder, the admin detail and the website
while its submissions and files stay; restore brings it back; removing the trash item deletes it with its submissions
and files.
