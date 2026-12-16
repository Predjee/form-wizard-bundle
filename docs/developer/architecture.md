# Architecture

> **Who is this for:** developers who need a mental model of the bundle before changing or extending it.
> **What you will know:** the bounded contexts and their dependencies, how requests and messages flow, and which tables hold what.

This page names internal classes so you can find your way in `src/`. Extensions use only the `@api` types listed in
[Extending](extending/README.md) and [Reference](reference.md) ([ADR 005](../adr/005-public-api-boundary.md)).

## Concepts

| Concept | In code | What it is |
|---------|---------|------------|
| Form | `FormInterface` | The form an editor builds in the Sulu admin: steps, fields, mails, webhooks. One language per form ([ADR 001](../adr/001-one-language-per-form.md)). |
| Step | `Step` | One page of the form, grouping fields. |
| Field | `Field` | One input or content block. Its type is a field type handler, looked up by key. |
| Submission | `SubmissionInterface` | What one visitor sent, with its `SubmissionStatus`. |
| Payment | `SubmissionPayment` | One payment attempt for a submission, with its `PaymentStatus`. Only with commerce on. |

## Context map

`src/` holds eleven bounded contexts, each a vertical slice with up to four layers (`Domain`, `Application`,
`Infrastructure`, `UserInterface`). A context may use another context's `Domain` and `Application` layers only.
`deptrac.php` enforces both rules ([ADR 007](../adr/007-bounded-contexts-as-vertical-slices.md),
[ADR 031](../adr/031-contexts-after-the-commerce-split.md)). Every context is stable; the money contexts
(`Pricing`, `Discount`, `Tax`, `Payment`, `Ordering`) are off by default. A new context may start `@experimental`,
and no stable `@api` type names one ([ADR 038](../adr/038-release-based-contracts.md)).

```mermaid
flowchart LR
    subgraph Core
        Form
        Submission
        Upload
        Notification
        Processing
    end
    subgraph Money["Money (yiggle_hive.commerce)"]
        Pricing
        Discount
        Tax
        Payment
        Ordering
    end
    Upload --> Form
    Submission --> Form
    Submission --> Upload
    Notification --> Submission
    Notification --> Upload
    Processing --> Notification
    Money --> Core
```

Every context also uses `Shared`, and the arrows into `Form` from `Notification` and `Processing` are left out. No
core context depends on a money context, and none reads the commerce switch: where core code needs a price or a
payment, it asks an `Application` port that a money context implements and that has a neutral default without it
(`FormPaymentProfileInterface` with `NoPaymentProfile`, `PriceCalculatorInterface` with `NullPriceCalculator`), and
where a mail, webhook payload or export carries more, the money contexts add it through the core's autoconfigured
contributors ([ADR 033](../adr/033-money-questions-through-a-port-and-contributors.md)). The money contexts use each other where deptrac lists it;
those cycles are known debt ([ADR 031](../adr/031-contexts-after-the-commerce-split.md)).

| Context | Owns |
|---------|------|
| `Shared` | Model replacement, compiler passes, setup checks, migration helpers, money and the neutral tax core. |
| `Form` | The form definition: steps, fields, field types, conditions, mail and webhook settings, the form admin. |
| `Submission` | The website form, completion, the submissions admin, export, retention and privacy. |
| `Upload` | Files sent through file fields, and their storage. |
| `Notification` | Confirmation, notification and lifecycle mails (`…\Mail\…`), outgoing webhooks and their attempts (`…\Webhook\…`). |
| `Processing` | Monitoring the asynchronous work after completion. |
| `Pricing` | What a form costs: price lines, the receipt and the order summary. |
| `Discount` | Discount codes and series. |
| `Tax` | Tax regimes around the neutral core (`eu_vat` with the official rate check and VIES, `own_rates`), tax rates and the customer's tax profile. |
| `Payment` | Payment attempts, payment providers and the payment tab of a form. |
| `Ordering` | Orders and their lines, invoices, refunds and the shop settings. |

`YiggleHiveBundle` is the only composition root: it loads `config/definition.php`, then
`config/services/<context>.php` per context with the money contexts last, so they can replace core aliases. Each
money context registers nothing while `yiggle_hive.commerce.enabled` is false.

The names from before the rename to Yiggle Hive are gone without aliases; only the released migrations keep their
namespace `Yiggle\FormWizardBundle\Migrations`, so `doctrine_migration_versions` keeps matching. Hosts rename
with the Rector set `rector/hive-rename.php` and UPGRADE.md. `PublicApiTest` fails when an old name shows up again.

## Website request

The form renders inside a Turbo frame. Every step posts back to the same URL; the visitor's answers stay in the
session until the last step.

```mermaid
sequenceDiagram
    participant Visitor
    participant SubmissionFlowController
    participant SubmissionFlow
    participant FlowEndStates
    participant FlowPages
    participant FlowFinisher
    participant CompletionService
    Visitor->>SubmissionFlowController: GET or POST /_hive/form/{id}
    SubmissionFlowController->>SubmissionFlow: run(request, form id)
    SubmissionFlow->>FlowEndStates: a page that replaces the steps?
    alt held payment, just finished or unavailable
        FlowEndStates-->>Visitor: result, success page or reason
    else the steps
        SubmissionFlow->>FlowPages: open the flow, handle the step
        alt not the last step
            FlowPages-->>Visitor: next step, answers kept in the session
        else last step valid
            SubmissionFlow->>FlowFinisher: finish
            FlowFinisher->>CompletionService: complete(form, answers)
            CompletionService-->>FlowFinisher: finished, refused, or a redirect to the payment
            FlowFinisher-->>Visitor: finish page, step with a message, or redirect
        end
    end
```

`SubmissionFlow` only orchestrates: `FlowEndStates` decides what replaces the steps, `FlowPages` runs the Symfony
form flow and knows when its last visible step was sent, `FlowGate` turns the submit gate's refusals into pages and
`FlowFinisher` completes a finished form, or finishes an editor's preview without storing anything.

`FormContentController` does the same for a form placed on a Sulu page. Spam checks (`SpamGuard`) run before
completion. One condition evaluator decides visibility on the server, and the JavaScript mirrors it
([ADR 011](../adr/011-one-condition-evaluator.md)).

## Submission processing

The request stores the submission and a Messenger worker does the rest
([ADR 010](../adr/010-asynchronous-submission-processing.md)).

```mermaid
sequenceDiagram
    participant CompletionService
    participant CompleteSubmissionHandler
    participant Gate as CompletionGateInterface
    participant Queue as Queue transport
    participant Worker as messenger:consume
    CompletionService->>CompleteSubmissionHandler: CompleteSubmission (sync)
    CompleteSubmissionHandler->>Gate: holds()
    CompleteSubmissionHandler->>CompleteSubmissionHandler: store, SubmissionCreatedEvent
    alt not held
        CompleteSubmissionHandler->>CompleteSubmissionHandler: SubmissionCompletedEvent
        CompleteSubmissionHandler->>Queue: ProcessSubmission, SendWebhook
    else held by a payment
        CompleteSubmissionHandler->>Gate: start()
        Gate-->>CompletionService: payment URL
        Note over Queue: PaymentStatusProcessor dispatches the completed event and ProcessSubmission once the payment completes
    end
    Worker->>Queue: fetch
    Worker->>Worker: SendConfirmationMailsHandler, SendWebhookHandler, SendStatusMailHandler
```

Handlers load what they need by UUID and are idempotent, so a retried message never sends a mail or a webhook
twice. A failing handler throws, and Messenger retries the message before it moves to the failure transport.

## Payment lifecycle

A submission and its payments have separate lifecycles. Every attempt is its own `SubmissionPayment` row; a
retry adds a row, so the history of attempts and refunds stays visible. The state rules are the bundle's own code on
the enums and entities, not Symfony Workflow ([ADR 043](../adr/043-use-a-symfony-component-where-it-solves-a-generic-problem.md)).

```mermaid
stateDiagram-v2
    [*] --> submitted
    submitted --> completed: nothing holds it
    submitted --> awaiting_payment: positive total
    awaiting_payment --> completed: an attempt is paid
    awaiting_payment --> cancelled
    completed --> [*]
    cancelled --> [*]
```

| Payment status | Submission |
|----------------|------------|
| `completed` | `completed`, unless it was cancelled |
| `failed`, `expired`, `cancelled` | stays `awaiting_payment`; the visitor can retry |
| `open`, `pending` | stays `awaiting_payment` |
| `refunded` | unchanged; a completed submission stays completed |

### Orders

A submission with a non-empty receipt places an *order* ([ADR 019](../adr/019-order-in-core-shop-in-bridge-product-in-pim.md)).
`SubmissionCreator` hands the receipt to `StoredReceiptsInterface` before it flushes, so the submission and its
order are written together. Core binds `NoStoredReceipts`, which stores nothing; Ordering binds `OrderBook`, which
turns the receipt into `Order` and `OrderLine` rows without recalculating anything. Lines are written once and never
updated. A discount becomes a line per VAT rate; lines sharing a position are one receipt line again when read.

Mails, exports, webhook payloads, the submission detail and the receipt page read a placed submission's receipt
through `SubmissionReceipts`: the stored lines, or a recalculation from the current form for submissions placed
before orders existed. `total_amount_cents` stays on the submission and equals the order total.

The questions are kept the same way ([ADR 036](../adr/036-submissions-keep-what-they-answered.md)): a placed
submission refers to a `FormDefinitionRecord` in `hive_form_definitions`, stored once per content by its hash.
Mails, webhook payloads and the submission detail read `SubmissionInterface::answeredForm()`, the live form with the
answered steps and questions; the export still lists the live form's columns.

The builder's field usage (`GET /admin/api/hive/forms/{id}/field-usage`) counts a form's orders through
`StoredReceiptsInterface::countForForm()`, 0 in core. Field types with a price part
(`PriceCalculatorInterface::pricesFieldType()`, [ADR 034](../adr/034-field-type-parts.md)) carry `priced="true"` on
their `hive_builder` tag, and their settings panel notes that earlier orders keep their price.

| Payment event | Order |
|---------------|-------|
| an attempt is `completed` | `paid` (`OrderPaidEvent`), also after an earlier attempt cancelled it; the order keeps that payment |
| another attempt is `completed` on a paid order, or one on a cancelled registration | unchanged; the money is extra (`ExtraPaymentReceivedEvent`) until an editor sends it back |
| the latest attempt `failed`, `expired` or `cancelled` | `cancelled`, unless already paid |
| no payment collected | stays `placed` |
| a refund is confirmed by the provider | `partially_refunded`, or `refunded` once all money went back |

**Refunds.** `OrderRefunds` refunds a selection of an order's items through a provider implementing
`RefundingPaymentProviderInterface`. `RefundCalculator` works out the amount from the stored lines only: each item at
what was paid for it after its share of the discount, units at cumulative shares so they add up to the line, and the
refund that empties the order takes what is left, so all refunds add up to the paid total. `RefundRepository::reserve()`
locks the order row (`SELECT … FOR UPDATE`) and stores the `Refund` (`hive_refunds`) before the provider is called;
parallel requests wait for the lock, and the unique (order, idempotency key) makes a repeated dialog return the refund
it already made. A provider that cannot be reached leaves the refund pending without a reference; `sync()`, run on
every webhook for the payment, sends it again with the same key and refreshes pending refunds. A full refund made in
the provider's dashboard is recorded as a refund of whatever was left. Each confirmed refund dispatches
`OrderRefundedEvent` with the refund; `RefundNotifier` then queues the `payment_refunded` mail and the
`submission.refunded` webhook, both once per refund (the occurrence is the refund's sequence).

**Invoices.** `InvoiceIssuer` issues the invoice when `OrderPaidEvent` arrives and the form's invoice mode is
*on payment*, and a credit note on `OrderRefundedEvent`: for the whole invoice on a full refund, for the refunded
lines only otherwise; it dispatches `InvoiceIssuedEvent` and
`CreditNoteIssuedEvent`. `Invoice` (`hive_invoices`) is an immutable snapshot of seller, customer, lines and VAT per rate
and scheme. Each line's tax and each breakdown row also store the EN 16931 VAT category code and VATEX exemption reason
(`InvoiceTaxCategory`), and each line its unit code, so an invoice can later be sent as an e-invoice. A unique key on (order, issue key) keeps a repeated webhook from issuing twice. Numbers come from
`hive_invoice_sequences`: `InvoiceNumberSequence` raises the row of the series and year inside the transaction that
stores the document, so the row lock serialises parallel payments and a rollback gives the number back.
`InvoiceRendererInterface` (`@api`) renders a document: `HtmlInvoiceRenderer` from the overridable template
`@YiggleHive/ordering/invoice/invoice.html.twig`, and `PdfInvoiceRenderer` (dompdf with remote resources, PHP
and JavaScript off) when `dompdf/dompdf` is installed. Customers open it through a signed link bound to invoice and
order (`hive_invoice`, 30 days); editors through `hive_invoice_download` with per-form access.

`OrderPlacedEvent` follows the submission's created event. `PaymentStatusProcessor` changes the order in the same
flush as the payment and the submission.

`SubmissionPayment::transitionTo()` applies `PaymentStatus::canTransitionTo()`: a completed attempt only moves to
refunded, and a refunded one never moves. The webhook and the return page both go through `PaymentStatusProcessor`,
so a repeated notification or return never completes a submission twice. Return URLs are signed
(`ReturnUrlServiceInterface`), and URL parameters never declare a payment successful. How to write a provider is
in [Payment providers](extending/payment-providers.md).

## Admin writes

The Sulu admin writes through `sulu_message_bus`. Every message has one synchronous handler, and the bus flushes
once ([ADR 003](../adr/003-admin-writes-via-sulu-message-bus.md)). Activities, trash and references use Sulu's own
mechanisms ([ADR 004](../adr/004-sulu-activity-trash-references.md)).

```mermaid
sequenceDiagram
    participant C as Admin controller
    participant B as sulu_message_bus
    participant H as Handler
    participant R as Repository
    C->>B: ModifyFormMessage + EnableFlushStamp
    B->>H: __invoke(message)
    H->>R: find, add or remove (no flush)
    H-->>B: form
    B->>B: DoctrineFlushMiddleware flushes once
    B-->>C: HandledStamp result
```

Invalid input throws `InvalidFormDefinition`, which the controller turns into a 422.

## Data model

The bundle owns its tables and ships their migrations ([ADR 012](../adr/012-bundle-owned-migrations.md)). The
The money tables also exist when commerce is off, so switching it on needs no migration.

```mermaid
erDiagram
    hive_forms ||--o{ hive_steps : has
    hive_steps ||--o{ hive_step_fields : places
    hive_step_fields ||--|| hive_fields : configures
    hive_forms ||--o{ hive_submission : receives
    hive_submission ||--o{ hive_sent_notifications : "mail log"
    hive_forms ||--o| hive_form_payment_settings : "Payment"
    hive_submission ||--o{ hive_submission_payment : "Payment attempts"
    hive_submission ||--o| hive_orders : "Ordering"
    hive_orders ||--|{ hive_order_lines : contains
    hive_submission ||..o{ hive_webhook_attempts : "by submission_uuid"
```

| Table | Holds |
|-------|-------|
| `hive_forms` | Form settings, locale, revision and webhooks (JSON). Replaceable entity, see [Own data](extending/own-data.md). |
| `hive_steps`, `hive_step_fields`, `hive_fields` | Steps, the placement of a field on a step (width, order) and the field's configuration. |
| `hive_submission` | Answers (`data`, JSON), status, total and currency, editor note and timestamps. Replaceable entity. |
| `hive_sent_notifications` | One row per mail type per submission, which keeps mails idempotent: claimed before sending (`claimed_at`), `sent_at` set after. |
| `hive_webhook_attempts` | The delivery log of every webhook attempt; references form and submission by UUID, without foreign keys. |
| `hive_orders`, `hive_order_lines` | Ordering: the order of a submission with prices (state, currency, total, the customer's tax profile and the billing name, address and reference) and its lines as the customer saw them: quantity, unit price, discount share, net, VAT, gross, the tax decision (category, rate, country, scheme) and where the price came from (field uuid, sub-field path, option value or discount code). Never recalculated. |
| `hive_tax_rates` | Tax: VAT rates administrators added per country and category with a start date (ADR 021). Only added, never changed. |
| `hive_form_payment_settings`, `hive_submission_payment`, `hive_discount_codes`, `hive_discount_code_series` | Payment and Discount: price settings per form, payment attempts, discount codes (which list their forms in JSON) and series of generated single-use codes, whose codes read their settings from the series. |

Frontend assets follow the same contexts ([ADR 013](../adr/013-frontend-assets-per-context.md)). Admin settings
screens are task-based tabs on Sulu form metadata and share the UI parts in `assets/admin/shared/ui/` with the builder
([ADR 015](../adr/015-settings-screens-for-editors.md)). Their look follows the Yiggle Hive brand
([ADR 040](../adr/040-own-admin-look.md)): colours, spacing, radii, shadows, motion and the focus ring come from
`tokens.js`, whose `textOn` lists the only text and background pairs a screen may use (each WCAG 2.2 AA, amber never as
text). The base components (`Button`, `ViewChips`, `FilterTokens`, `Popover`, `Card`, `Block`, `Avatar`, `Badge`,
`Switch`, `ChoiceCards`, `Note`, `Icon`) add one stylesheet to the page on first use for hover, focus, motion and narrow
screens, and switch motion off under `prefers-reduced-motion`. No colour is written outside `tokens.js`.

Every dialog is a Hive `Dialog` (a title, its content, *Cancel* and an optional confirm button) on `DialogFrame`: a
labelled `role="dialog"` with `aria-modal`, Tab kept inside, Escape to cancel and focus given back on close. Sulu's own
`Dialog` is not used, because it has no dialog role; controls inside a dialog are Hive's native ones, since Sulu's
popovers open below it.

Money screens use three more parts of that kit ([ADR 020](../adr/020-frontend-contract.md) rules 11 to 13):

- `MoneyText` shows an amount in minor units (cents for the euro) with the currency and locale the server sends. `money.js` builds the exact decimal string and lets `Intl` format it, so no float ever holds money.
- `StatusBadge` shows a payment, order, invoice or refund state with one tone and EN/NL label (`yiggle_hive.status.<kind>.<state>` in the `admin` domain), defined in `statusBadges.js`. A state the admin does not know yet reads *Unknown*.
- `ConsequenceDialog` confirms a money action: a title, the consequences as sentences, an optional irreversibility notice and a confirm button that names the action and the amount ("Refund € 45,00"). Focus stays inside, Escape cancels, and both buttons are disabled while `onConfirm`'s promise runs. `consequenceDialogState.js` refuses a second confirm in the same tick. The caller passes translated texts and closes the dialog on success.

## Sulu internals we rely on

Sulu gives no BC promise for types it marks `@internal`. The bundle uses each one in a single class, so a Sulu change
breaks one place. `SuluInternalsTest` fails when another class starts using one, and the scheduled
[Sulu 3.x-dev workflow](../../.github/workflows/sulu-dev.yml) runs the checks against Sulu's next release every week.

| Sulu type or contract | Only used in | Why there is no public alternative |
|---|---|---|
| `SchemaMetadataProvider` | `FormSchema` | Code-defined admin forms ([ADR 016](../adr/016-settings-sections-in-php.md)) need the same JSON schema Sulu builds for XML forms. |
| `ContentView` | `FormSelectionPropertyResolver` | Sulu's public `PropertyResolverInterface` declares it as the return type, and Sulu's docs tell custom resolvers to return it. |
| The `_sulu` request attribute (`RequestAttributes`) | `SuluPreviewPageResolver` | The form preview route lies outside any webspace, so the page template gets its webspace, portal and locale from a request context the bundle builds itself. |

`ReferenceRepositoryInterface` is public; only its `flush()` is internal, and the bundle does not call it.
