# ADR 004: Integrate forms with Sulu Activity, Trash and References

## Status

Accepted (2026-11-27). Activity (FW-821a), Trash (FW-821b) and References (FW-822) are implemented.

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
- **ReferenceBundle:** records where a resource is used. Sulu's page, snippet and article reference refreshers ask
  each property's `ContentView` for its references, so a property resolver that declares one is all a resource needs
  to be tracked. The admin shows them in a reference list view and in a "referenced by" dialog on delete.

Admin writes already run as messages on `sulu_message_bus` and are flushed by Sulu's flush middleware (ADR 003), so
the handlers are the single place where every admin change to a form passes.

## Decision

1. **Activity.** The form admin message handlers record one `Form\Application\Admin\FormActivity` per change
   (created, modified, removed; the trash item handler records restored) through the
   `Form\Application\Admin\FormActivityLogInterface` port. Its Sulu adapter,
   `Form\Infrastructure\Sulu\Activity\SuluFormActivityLog`, turns each entry into a
   `Form\Infrastructure\Sulu\Activity\WizardForm*ActivityEvent` and hands it to Sulu's `DomainEventCollectorInterface`.
   The events extend `WizardFormActivityEvent`, which carries the form uuid and title (not the entity, so a removed
   form can still be described) and the raw admin payload. Resource key is `FormAdminKeys::RESOURCE_KEY` (`hive_forms`),
   security context `FormAdminPermissions::SECURITY_CONTEXT`. Sulu dispatches them after the flush; the handlers never
   dispatch themselves. The activity texts are the `sulu_activity.resource.hive_forms` and
   `sulu_activity.description.hive_forms.*` keys in `translations/admin.*.yaml`. Trash and references follow the same
   shape: `FormTrashInterface` (adapter `SuluFormTrash`) and `FormReferencesInterface` (adapter `WizardFormReferences`),
   so the admin use case and controller depend on no Sulu class (ADR 007). Submissions follow the same pattern
   (FW-962): `Submission\Application\Admin\SubmissionActivityLogInterface` records modified and removed as
   `Submission*ActivityEvent` under resource key `hive_submissions`, titled with the form title; they have no trash.
   Every other admin delete is logged the same way (FW-969): `Commerce\Application\Admin\CommerceActivityLogInterface`
   records removed discount codes (`hive_discount_codes`, titled with the code) and series (`hive_discount_code_series`,
   one entry for the series and its codes), and `Processing\Application\Admin\ProcessingActivityLogInterface` records
   removed failed messages (`hive_failed_messages`, titled with the transport id). Removing a failed message flushes no
   entity manager, so `SuluProcessingActivityLog` dispatches the collector itself.
2. **These are not bundle domain events.** ADR 002 events are framework-free facts in `<Context>/Domain/Event` that
   hosts listen to. Activity events are Sulu admin integration: they extend a Sulu class, live in
   `Infrastructure/Sulu/Activity`, are `@internal`, and are named `*ActivityEvent` so the two never mix.
3. **Trash keeps the data in place (FW-821b).** Removing a form in the admin marks it trashed instead of deleting it,
   and stores a Sulu trash item that holds only the form uuid. Submissions, files, payments and mails stay where they
   are. Restoring clears the mark. Removing the trash item for good runs today's hard delete, so
   `Submission\Infrastructure\Doctrine\RemoveFormSubmissionsListener` still removes submissions and files. Trashed forms
   are filtered out explicitly by the repository queries that serve the admin list, the website and the content
   selection; there is no global Doctrine filter.

   - `BaseWizardForm::$trashedAt` (`hive_forms.trashed_at`) with `moveToTrash()` / `restoreFromTrash()`.
   - `RemoveWizardFormMessageHandler` trashes the form and calls `TrashManagerInterface::store()`.
   - `Form\Infrastructure\Sulu\Trash\WizardFormTrashItemHandler` stores, restores (collecting
     `WizardFormRestoredActivityEvent`) and removes for good; its restore configuration opens the form's edit view.
   - `WizardFormRepositoryInterface`'s finders skip trashed forms; `findTrashedByUuid()` and
     `findAllIncludingTrashed()` (retention) reach them. The admin list filters on the hidden `trashedAt` list
     property.

4. **References come from the content property, not a refresher of our own.** Forms do not embed other resources, so
   the bundle has nothing to refresh. `Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver` returns
   `ContentView::createResolvableWithReferences()` with resource key `hive_forms`; Sulu's existing refreshers then store
   a reference per page, snippet or article, locale and stage whenever that content is saved, or on
   `sulu:reference:refresh`.

   - `FormAdmin` adds Sulu's *Insights* resource tab to the form edit view, as on media: the activity list
     (`ActivityViewBuilderFactoryInterface`) and the reference list (`ReferenceViewBuilderFactoryInterface`), each only
     with its bundle installed and its permission granted. Tab order 6144 keeps it after the tabs other contexts add.
   - `Form\Infrastructure\Sulu\Reference\WizardFormReferences` lists the referencing resources, one per resource
     across locales and stages; without SuluReferenceBundle it returns none.
   - `DELETE /admin/api/hive/forms/{id}` answers 409 with Sulu's referencing-resources payload (code 1106) while the form
     is referenced, unless `force=true`. Sulu's delete toolbar action and list show their "delete anyway?" dialog and
     repeat the request with `force=true`. The warning is not a block: removing still goes to the trash (3).

5. **Admin search follows the activity.** Forms are a resource of Sulu's admin search (`sulu_search.admin.resources`,
   prepended only when SuluSearchBundle is installed), opening the edit view and limited to the forms security
   context. `Form\Infrastructure\Sulu\Search\AdminFormReindexProvider` feeds the `admin` index with the title of every
   form that is not trashed; `AdminFormIndexListener` listens to the four `WizardForm*ActivityEvent`s and asks Sulu to
   reindex that one form, so a trashed form's document is deleted and a restored one comes back. Forms are not
   localised in the admin, so the documents carry no locale.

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
- Editors see where a form is used before removing it, with Sulu's own dialog and tab, and no bundle JavaScript.
- Trash never copies submission data: the trash item stays small however many submissions a form has, files never
  move, and restoring works across schema changes because nothing was serialized.

*Negative*

- Activity payloads store the raw admin request, which for a large form is a large JSON blob per change. This is what
  Sulu does for its own resources.
- With Trash, every query that serves a form to the admin list, the website or content selection must exclude trashed
  forms; a new query that forgets it shows a trashed form. The finders exclude them by default, so only new queries
  outside them carry this risk.
- References are only as fresh as the last save of the embedding content: a host upgrading from v0.4.2 must run
  `sulu:reference:refresh` once, and a form embedded through a property type other than `single_wizard_selection`
  is not tracked.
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
- **A reference refresher for forms:** Sulu's refreshers walk the resource that *contains* references; forms contain
  none, and the pages that embed them already have refreshers.
- **Block removing a referenced form:** Sulu lets editors remove referenced media and snippets after a warning; with
  Trash in place a removal is reversible, so a hard block would only get in the way.
- **A Doctrine SQL filter that hides trashed forms everywhere:** the processing worker, retention and the final purge
  must still see them; turning a global filter off in those places is easier to get wrong than filtering the few
  queries that serve forms to people.

## Affected contexts

`Form` (`Application/Admin`, for Trash the domain model and repository, for References `Infrastructure/Sulu` and
the admin controller), `Submission` (hard delete on purge).

## Enforcement

`tests/Functional/Shared/AdminWriteMessagesFunctionalTest` asserts that create, modify and remove each collect the
matching activity event for `hive_forms`. `tests/Functional/Form/FormTrashFunctionalTest` runs the trash
round trip through Sulu's `TrashManager`: remove hides the form from every finder, the admin detail and the website
while its submissions and files stay; restore brings it back; removing the trash item deletes it with its submissions
and files. `tests/Unit/Form/Infrastructure/Sulu/Reference/WizardFormReferencesTest` asserts that the selection
property declares the `hive_forms` reference and that referencing resources are listed once each.
