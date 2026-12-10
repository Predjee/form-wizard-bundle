# ADR 031: Split Commerce into Pricing, Discount, Tax, Payment and Ordering, and merge Mail and Webhook into Notification

## Status

Accepted (2026-12-10). Supersedes point 1 (the context list) of
[ADR 007](007-bounded-contexts-as-vertical-slices.md), as step 2 of
[ADR 030](030-target-architecture-before-1-0.md).

## Context

`Commerce` held 273 files: prices, discount codes, tax rates and decisions, payment providers, orders, invoices,
refunds and the shop settings. Its deptrac rule said only "Commerce may use the core", so nothing stopped one part
from reaching into another, and Catalog and Shop ([ADR 023](023-one-package-with-catalog-and-shop.md)) would have
built on one undivided block. `Mail` and `Webhook` were two contexts for one concern: telling someone about a fact
of a submission.

0.6 already changes every namespace for hosts (`Yiggle\FormWizardBundle\` to `Yiggle\Hive\`), so the `@api` types
can land in their final context now, once.

## Decision

1. **Contexts.** `src/` holds eleven contexts. The core is `Shared`, `Form`, `Submission`, `Upload`, `Notification`
   and `Processing`; the money contexts are:

   | Context | Owns |
   |---------|------|
   | `Pricing` | `PriceCalculator`, price lines, the receipt, the order summary and its website controller. |
   | `Discount` | `DiscountCode`, `DiscountCodeSeries`, holds and usage, the discount admin. |
   | `Tax` | Tax rates and findings, the official rate check, VAT numbers, `CustomerTaxProfile`, `SalesRegion`. |
   | `Payment` | `#[AsPaymentProvider]`, `PaymentProviderInterface`, Mollie and the fake provider, `SubmissionPayment`, the per-form `PaymentSettings`, the payment tab. |
   | `Ordering` | `Order`, `OrderLine` and `#[AsOrderLineSource]`, invoices, refunds, retention, the shop settings. |

   `Notification` keeps one namespace per channel below each layer (`Notification\Application\Mail\…`,
   `Notification\Application\Webhook\…`) and one `Domain\Model` for `SentMail` and `WebhookAttempt`.

2. **One switch.** `yiggle_hive.commerce.enabled` stays the switch of all five money contexts
   ([ADR 009](009-forms-core-commerce-optional.md)). `config/services/shared.php` sets it; each money context's
   `config/services/<context>.php` returns early while it is off and adds its controller directories through
   `ModuleRoutes`. Each context maps its own `Domain\Model` for Doctrine, also while switched off.

3. **Nothing cross-cutting is named Commerce.** Admin keys, activity logs and `Admin` classes are per context:
   `PaymentAdminKeys`, `DiscountAdminKeys`, `OrderingAdminKeys`; `DiscountActivity` and `OrderingActivity` with their
   Sulu logs; `PaymentAdmin`, `DiscountAdmin`, `OrderingAdmin`. The setup check of the providers is
   `PaymentProviderCheck`. The configuration key, parameters, security contexts, translation keys and Stimulus
   identifiers keep `commerce` in their names: they are host data and name the optional group.

4. **Money contexts may use each other, as listed.** The rules in `deptrac.php` are:

   ```mermaid
   flowchart LR
       Pricing --> Discount & Tax & Payment & Ordering
       Discount --> Payment
       Tax --> Payment & Ordering
       Payment --> Discount & Tax & Ordering
       Ordering --> Tax & Payment
   ```

   Every money context also uses the core; no core context uses a money context. The cycles are known debt from the
   undivided module: the per-form `PaymentSettings` embeddable carries settings of four contexts (payment mode,
   discount codes, buyers and sales region, invoice mode), and payments and orders refer to each other through
   refunds and `OrderPaidEvent`. Untangling them changes the schema and belongs to the aggregate work of ADR 030.
   Infrastructure of one money context may use `Payment\Infrastructure` (the payment tab's visibility conditions)
   and, in `Ordering`, `Tax\Infrastructure` (country choices); UI may use `Submission\UserInterface` as before.

5. **Templates and admin assets follow the context.** `templates/{pricing,payment,ordering,notification}/…`,
   `assets/admin/{discount,tax,payment,ordering,notification}/…` with one `register<Context>()` each, and
   `assets/controllers/pricing/` for the receipt trigger.

## Consequences

### Positive

- Each money context is small enough to review, and deptrac says which one may use which.
- The `@api` types of payment, ordering and tax have their final namespace before 1.0.
- Catalog and Shop build on `Pricing` and `Ordering` instead of on all of commerce.

### Negative

- Hosts rename namespaces and move template overrides once more in 0.6; the 0.5 names stay aliases, Rector renames
  them, and an override at an old template path is silently ignored.
- The cycles between money contexts remain until `PaymentSettings` is split per context.

## Alternatives considered

- **Split `PaymentSettings` in the same step.** It would remove most cycles, but it is a schema change with a data
  migration in what is otherwise a move; it lands with the aggregate work of ADR 030 instead.
- **Keep `Commerce` as a parent namespace (`Commerce\Payment\…`).** One level deeper for every type, and Catalog and
  Shop would still depend on one block.
- **Park shared admin pieces in `Ordering`.** Fewer files, but `Discount` and `Tax` would depend on `Ordering` only
  for a constants class and an activity log.

## Affected contexts

`Pricing`, `Discount`, `Tax`, `Payment`, `Ordering`, `Notification` (formerly `Commerce`, `Mail`, `Webhook`), and
`Shared` for the switch and `ModuleRoutes`.

## Enforcement

- deptrac (`deptrac.php`): one rule per context; no core context lists a money context; the money rules list exactly
  the dependencies above.
- `tests/Unit/Shared/PublicApiTest.php`: every old name in
  `FormWizardNames::MOVED` resolves.
- `tests/Integration/Shared/LegacyExtensionPointNamesTest.php` and `tests/Functional/Shared/UpgradedNamesFunctionalTest.php`:
  hosts written against 0.5 names still boot.
