# ADR 033: Ask money questions through one port and let the money contexts contribute

## Status

Accepted (2026-12-10). Carries out point 3 of [ADR 030](030-target-architecture-before-1-0.md) as its step 4.
Supersedes the `FormPaymentProfileInterface` row of point 2 and the `CommerceFeature` sentence of point 3 of
[ADR 009](009-forms-core-commerce-optional.md).

## Context

`Form\Application\Commerce\CommerceFeature` answered "is commerce on" and four questions about a form (does it cost
money, does it collect a payment, its currency, does it show a receipt). Fourteen classes in the core asked it and
took another path when the answer was no: the form admin, the field settings, the submission list, export and
export filters, the sample submission, the submission flow, the website Twig functions, the mail variables, both
mail settings sections, the webhook payload and the processing overview. The admin JavaScript read the same switch
as `yiggle_hive.commerceEnabled` to hide mail variables and the refund event.

The switch lives in configuration, so the core read a fact about an optional context instead of asking that context.
Each new optional slice (Catalog, Shop) would add more branches.

## Decision

1. **`CommerceFeature` is removed.** No core class reads `yiggle_hive.commerce.enabled`; only the money contexts'
   service files and `ModuleRoutes` do.

2. **One port with a neutral default answers the money questions.**
   `Form\Application\Pricing\FormPaymentProfileInterface` (moved from `Form\Application\Commerce`) asks:

   | Method | Question |
   |--------|----------|
   | `offersPrices()` | Can forms carry prices here (price settings, receipt in mails, totals in lists)? |
   | `offersPayments()` | Can submissions wait for a payment here (the *awaiting payment* status, payment columns, refunds)? |
   | `costsMoney($form)`, `collectsPayment($form)`, `currency($form)`, `showsReceipt($form)` | The same questions for one form. |

   The core registers `NoPaymentProfile` (nothing costs money, currency `EUR`); `Payment` replaces the alias with
   `FormPaymentProfile` when it is loaded. The answers are domain questions, not a switch: a later slice that sells
   without payments answers `offersPrices()` without `offersPayments()`.

3. **Money contexts contribute to core documents through the core's autoconfigured interfaces.**
   - Mail variables: `Notification\Application\Mail\Port\MailContextProviderInterface` gains `variableNames()`, the
     names the editor's *Insert data* picker offers. `Pricing` adds `total` through `TotalMailContextProvider`;
     `Payment` keeps `payment_status`.
   - Webhook payload: `Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface` (`@api`,
     replaces `WebhookSubmissionFieldsInterface`) adds keys to `submission` and top-level sections. `Pricing` adds
     `currency`, `totalCents` and `receipt` through `PriceWebhookContributor`; `Payment` and `Ordering` add their
     status and document numbers as before.
   - Admin JavaScript: `NotificationAdmin` serves the config key `yiggle_hive_notification` with the picker's
     general variables and whether refunds exist; `yiggle_hive.commerceEnabled` is gone.

4. **Twig asks about the form.** `hive_commerce_enabled()` is replaced by `hive_costs_money(form)`, next to
   `hive_shows_receipt(form)`.

Questions that belong to a field type (price settings in the field editor, price columns in the export) ask the
port until [ADR 030](030-target-architecture-before-1-0.md) point 4 moves price fields to `Pricing`.

## Consequences

*Positive.* The core states what it needs to know in domain terms and works without any money context loaded.
Hosts add a webhook field or section through one `@api` interface, the way the money contexts do.

*Negative.* Hosts that called `hive_commerce_enabled()`, implemented `WebhookSubmissionFieldsInterface` or read
`yiggle_hive.commerceEnabled` in admin JavaScript change their code. A webhook without payments no longer carries
`currency`, `totalCents` and `receipt` set to `null`; the keys are absent, like `paymentStatus` already was.

## Alternatives considered

- **Keep `CommerceFeature` and rename it.** The core would still branch on a switch it does not own.
- **One contributor interface per core screen right now** (list columns, mail settings fields, field settings).
  Those screens move with the field type contract (ADR 030 point 4) and the final aggregates; building their
  contributors first would build them twice.
- **Keep `null` keys in the webhook payload.** The core would have to know the money keys of the document.

## Affected contexts

`Form`, `Submission`, `Notification`, `Processing` (ask the port); `Pricing`, `Payment`, `Ordering` (implement it
and contribute).

## Enforcement

- deptrac: no core context depends on a money context (`deptrac.php`).
- `tests/Unit/Shared/CommerceSwitchTest.php`: only the money contexts' service files and `ModuleRoutes` read
  `yiggle_hive.commerce.enabled`.
- `tests/Functional/Payment/CommerceDisabledFunctionalTest.php` runs the core without the money contexts.
