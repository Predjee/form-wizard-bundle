# ADR 012: Forms are the core, commerce is an optional module

## Context

The bundle's value is dynamic, multi-step forms with conditions and dynamic mails. These are generic: contact
forms, quote requests, product configurators, return requests, sign-ups.

Over 0.4 to 0.6 commerce grew into the core instead of next to it:

- `WizardSubmission::$status` is a `PaymentStatus` (`open`, `pending`, `completed`, `cancelled`, `failed`,
  `expired`, `refunded`). Every submission has a payment lifecycle, even when no payment is involved. About 20
  classes read this field, among them the capacity counter, export, purger, admin list and processing dashboard.
- Payment data (`totalAmountCents`, `currency`, `paymentReference`, `provider`, `returnUrlSigned`,
  `paymentStartedAt`, `paidAt`) sits on the submission. One submission can therefore only have one payment
  attempt. A retry overwrites the previous attempt, and a refund has nowhere to live.
- `WizardForm` is an 832-line entity with about 45 fields mixing form, mail, payment, availability, discount,
  GDPR, webhook and display settings. `WizardFormInterface` grows with every feature.
- Phase 6 (capacity, closing date, discount codes, VAT, quantity × price) follows the needs of event registration.
  Each feature is generic on its own, but together they pull the bundle towards a registration platform.

The bundle should be usable *inside* any site, including a webshop (quote, configurator or return forms, an
optionally paid request). It should not become a webshop itself (catalogue, stock, cart, shipping, invoices);
that is a different domain with dedicated tools.

The bundle is pre-1.0, so a backwards-incompatible change is cheapest now.

## Decision

1. **The submission has its own lifecycle.** A new `SubmissionStatus` enum describes the form's own state:
   `submitted`, `awaiting_payment`, `completed`, `cancelled`. It replaces `PaymentStatus` on `WizardSubmission`.
   Only the commerce module moves a submission into or out of `awaiting_payment`.
2. **Payments are separate records.** A new `SubmissionPayment` entity (many per submission) holds amount,
   currency, provider, reference, its own `PaymentStatus`, the signed return URL and timestamps. The
   submission keeps only the calculated total. Retries and refunds become new or updated payment rows, and
   `PaymentStatus` keeps its current transition rules on that row.
3. **`WizardForm` is split into Doctrine embeddables** per concern: `MailSettings`, `PaymentSettings`,
   `AvailabilitySettings` (capacity, closing date, closed message), `CompletionMessages` (success and payment
   texts, success link). Column names stay the same through `columnPrefix: false` or explicit column names, so the
   table does not change. `WizardFormInterface` exposes the embeddables instead of every single getter.
4. **Commerce is an optional module** behind `yiggle_form_wizard.commerce.enabled` (default `false` from 1.0).
   Commerce covers price calculation, payment providers, discount codes, VAT, quantity × price, the receipt,
   payment mails and payment webhooks. When it is disabled:
   - its services, routes and Messenger handlers are not registered;
   - the price, payment and discount admin tabs and field types (quantity × price, price options) are hidden;
   - completing a form goes straight from `submitted` to `completed`.
   The core talks to commerce only through the existing events (`WizardSubmissionCreatedEvent`,
   `WizardSubmissionCompletedEvent`) and a small `CompletionGateInterface` that commerce implements to say "hold
   this submission for payment".
5. **Mails follow lifecycle events, not payment statuses.** Lifecycle mails are types in a registry
   (`LifecycleMailTypeInterface`). Commerce adds `payment_failed` and `payment_reminder`; the existing
   `StatusMailType` is that commerce part. The core completion mail stays the regular customer mail. Core types
   for `submitted` and `cancelled` are added only once a core flow reaches those states (amended in FW-702b).
6. **Feature freeze on commerce** until this ADR is implemented. Capacity and closing date stay in the core
   (they apply to free forms too) but count `completed` and `awaiting_payment` submissions instead of payment
   statuses.

Out of scope: catalogue, stock, cart, shipping, invoicing and order management.

## Consequences

- Positive: a plain form has no payment concepts, no payment columns in use and no payment tabs in the admin.
- Positive: multiple payment attempts and refunds can be modelled correctly, which also simplifies
  `PaymentStatusProcessor` and the webhook handling (FW-005, FW-006).
- Positive: `WizardForm` and `WizardFormInterface` become readable and stop growing with every feature.
- Negative: two Doctrine migrations with data migration (status mapping, moving payment columns into
  `SubmissionPayment`). Host projects must run them and review custom code that reads `getStatus()` or the
  payment getters on the submission.
- Negative: a backwards-incompatible change to the public API (`WizardSubmissionInterface`,
  `WizardFormInterface`, events carrying payment data). It must ship as one minor release (0.7.0) with an UPGRADE
  note.
- The tests for FW-401, FW-402 and FW-403 are written after FW-701 and FW-702, so they are not written twice.

Implemented by FW-700 (form settings as embeddables), FW-701 (submission lifecycle and payment records) and
FW-702 (commerce as an optional module), in that order.
