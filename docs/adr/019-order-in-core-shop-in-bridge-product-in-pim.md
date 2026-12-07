# ADR 019: The bundle owns the order, a shop bridge owns the shop, the PIM owns the product

## Status

Accepted (2026-12-04). Amended by [ADR 021](021-shop-settings-and-tax-rates.md): administrators keep tax rates
current in *Shop settings*, the seller has a VAT status, and a second reduced category exists.
Amended by [ADR 023](023-one-package-with-catalog-and-shop.md), which replaces the PIM and bridge points with an own
`Catalog` and `Shop` slice in this package.

## Context

Paying forms now cover event registrations, bookings and simple orders. Three gaps show up as soon as those forms are
used for real sales, and two more show up when they are combined with a product catalogue.

- **No order record.** A submission stores answers and `total_amount_cents`. The lines behind that total are
  recalculated from the form definition by `PriceCalculator` each time something needs them (`WizardReceiptInterface`).
  When an editor changes a price or removes an option after the sale, the receipt, export and webhook no longer
  match what the customer paid. Invoices, credit notes and refunds need lines that never change.
- **VAT is a Dutch rate, not a category.** `Form\Domain\Vat\VatRate` is an enum of the Dutch rates (`21`, `9`, `0`,
  `exempt`), stored as such in the field configuration. EU sales to consumers in other member states (OSS), reverse
  charge for business customers and a change of rate on a given date cannot be expressed.
- **No invoice and no refund.** `PaymentStatus::Refunded` exists as a status only. Businesses that sell through a
  form need a numbered invoice and a credit note when they refund, and want to refund from the admin.
- **Sulu's product bundle is a PIM only.** `sulu/product-bundle` (branch `3.0`, no release yet) models products,
  variants, attributes, families and associations. It has no price, VAT, stock, cart, checkout or order. It does
  support custom attribute types (`AttributeTypeInterface`).
- **A cart is not a form.** A wizard runs one form in one session. A cart spans product pages and visits.

The `@api` boundary (ADR 005, amended by FW-960) is frozen at 1.0. Anything a shop needs from this bundle has to be a
stable contract by then, or the shop waits for 2.0 or builds on `@internal` types.

## Decision

Split the responsibilities over three packages and put everything in the bundle that is about *an order* before 1.0.

```mermaid
flowchart LR
    subgraph pim[sulu/product-bundle]
        Product[Products, variants, attributes]
    end
    subgraph bridge[yiggle/form-wizard-shop-bridge]
        Catalogue[Catalogue content types]
        Cart[Cart]
        Prices[Price list per variant]
        TaxAttr[Tax category attribute type]
        Kind[Checkout form kind, B2C / B2B profiles]
    end
    subgraph bundle[yiggle/form-wizard-bundle]
        Forms[Forms, builder, submissions]
        Commerce[Commerce: orders, tax, invoices, refunds, availability]
    end
    Product --> Catalogue
    Product --> TaxAttr
    Cart -->|order line source| Commerce
    Kind -->|form kind| Forms
    Prices -->|option source, price| Commerce
```

1. **The PIM owns the product.** Product data, including its *tax category*, lives in `sulu/product-bundle`. The
   bridge ships the tax category as an attribute type; the PIM never holds a rate or a price.
2. **The bundle owns the order** (in `Commerce`, so forms-only sites keep ADR 009's promise):
   - **An order per paid submission:** a `Commerce` aggregate created in the transaction that places a submission
     with a non-empty receipt. Its lines (description, quantity, unit price, discount share, net/tax/gross, source
     reference) are written once and never recalculated. Receipts, mails, exports, webhooks, invoices and refunds read
     them. `SubmissionPayment` keeps its submission reference; the order follows the payment, and
     `PaymentCompletionGate` still decides when a submission completes.
   - **Tax** is a category on the price field or product and a *tax decision* stored per line: rate, country applied
     and scheme (domestic, other EU country, reverse charge, exempt, outside the EU). An `@api` resolver decides it
     from category, the seller's tax profile, the customer's country and type, and the date. Rates are bundled data
     per EU country, maintained by bundle releases, plus entries administrators add with a start date in *Shop
     settings* ([ADR 021](021-shop-settings-and-tax-rates.md)). Rounding stays exactly as `VatPart::forLine` does
     today. `VatRate`'s values become the categories `standard`, `reduced`, `zero` and `exempt`; ADR 021 adds
     `reduced_2`.
   - **Business details** (seller name, address, VAT number, VAT status, bank account, invoice number format) and
     tax rates are edited in the Sulu admin under *Shop settings*, not in YAML, because an organiser changes them
     without a deploy (ADR 021).
   - **Invoices and credit notes** are immutable snapshots with gap-free numbering per series, allocated under a row
     lock in the payment status transaction. A refund creates a credit note; an invoice is never edited.
   - **Refunds** go through a separate `@api` provider interface, so `PaymentProviderInterface` keeps its signature
     and providers without refunds keep working.
   - **Availability** generalises today's form capacity and option capacity into a port keyed by an item reference,
     with reservations that expire with an unpaid submission, so the bridge can plug in product stock.
3. **The bundle offers three extension points** (`@api`, *implement* kind per FW-960) that the bridge needs and that
   are useful without it:
   - **Form kinds:** a registered kind decides which field types the builder offers, which steps it requires and
     under which admin navigation item its forms are listed. The bundle registers the default kind; existing forms
     are of that kind.
   - **Option sources:** a choice field takes its options, prices and tax categories from a source instead of the
     field configuration.
   - **Order line sources:** a checkout form takes lines from a source (the bridge's cart) next to its price fields.
4. **The bridge owns the shop:** catalogue and cart content types, the cart (session for guests, database for
   logged-in customers), price lists per variant in cents, the checkout form kind with B2C and B2B profiles, and a
   *Shop* navigation item in the Sulu admin. It depends only on `@api` types of the bundle and follows the frontend
   contract of [ADR 020](020-frontend-contract.md).
5. **A pack installs the whole.** `yiggle/sulu-shop-pack` (Composer type `symfony-pack`) requires the three
   packages. Each package keeps its own Flex recipe; migrations and the admin build stay documented steps,
   because a recipe cannot run them.

## Consequences

*Positive.* What a customer paid stays provable after any form change. Paying forms gain invoices, refunds and EU VAT
without a shop. The bridge proves the extension model: if it cannot be built on `@api` types, the gap shows before
1.0. Sulu keeps a clean PIM and the shop does not compete with it.

*Negative.* 1.0 moves later by the tickets FW-981 to FW-994. Commerce grows tables (orders, order lines, invoices,
refunds, reservations, business details) and a migration rewrites the VAT values in field configuration. Three
packages and a pack must be released and tested together; the bridge depends on a PIM without a release yet. Invoice
PDFs need a rendering library, which must stay optional for shared hosting.

## Alternatives considered

- **A shop inside this bundle:** a cart, catalogue and shipping would make the bundle a webshop platform that
  forms-only sites carry along, and would tie the bundle's release cycle to `sulu/product-bundle`.
- **Order lines and tax after 1.0:** order lines change what receipts, exports and webhooks read, and the tax
  resolver and refund interface are new `@api` contracts. Adding them after 1.0 would either break the promise or
  leave a second, parallel model next to the first.
- **Prices and VAT rates in the PIM:** rates depend on the customer's country, type and date, and prices on customer
  and channel. Both are commerce data; Sulu's PIM deliberately has neither.
- **The cart as a repeatable field in a form:** a form runs in one wizard session, while customers add products
  from many pages over several visits.
- **One recipe installing everything:** a Flex recipe configures its own package only; a pack is the supported way to
  install several.

## Affected contexts

`Commerce` (orders, tax, invoices, refunds, business details), `Form` (`VatRate`, form kinds, option sources, builder
palette), `Submission` (availability, order line sources at completion), `Mail` and `Webhook` (read stored lines),
`Shared` (`Money`).

## Enforcement

- `PublicApiTest` and the BC check (FW-922) keep the new extension points `@api` and stable after 1.0.
- `deptrac.php` keeps orders, tax and invoices inside `Commerce`; core reaches them through ports with neutral
  defaults (ADR 009).
- FW-993 builds a proof-of-concept bridge against `@api` types only; a needed `@internal` type is a failing
  acceptance criterion, not a workaround.
- Order line immutability and gap-free numbering are covered by tests in FW-983 and FW-989, including the MySQL
  concurrency suite (FW-967).
- FW-982's guardrails and FW-994's review cover the security of every new surface.
