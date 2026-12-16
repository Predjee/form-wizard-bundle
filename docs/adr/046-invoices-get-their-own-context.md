# ADR 046: Give invoices their own context, laid out from zones and blocks

## Status

Accepted (2026-12-16)

## Context

Invoices live in `Ordering` since 0.6: the snapshot, numbering, issuing, credit notes, the renderer and the admin
parts, about forty classes. 0.8 adds layouts with versions, a block extension point and e-invoicing over Peppol
([ADR 045](045-invoices-and-customer-account-get-their-own-release.md) §3). Added to `Ordering`, that context would
hold two subjects with their own reasons to change: what an order is and owes, and how a document about it looks and
travels.

Invoices also leak into contexts that do not own them: `Payment` stores the answer to *Send an invoice?* in its
`PaymentSettings` (`InvoiceMode`) and shows the documents block in the inbox, and `Ordering` asks the invoice
repository whether an offline payment can still be undone.

The money contexts became stable in 0.7, so moving invoice types is a break for hosts that use them. Before 1.0 a
break with an UPGRADE step is allowed ([ADR 030](030-target-architecture-before-1-0.md)); after 1.0 it is not.

## Decision

1. **A new context `Invoicing`** owns invoices and credit notes: the snapshot (`Invoice`), numbering
   (`InvoiceSequence`, `InvoiceNumberFormat`), issuing (`InvoiceIssuer`, `MissedInvoices`), layouts
   (`InvoiceLayout`, `InvoiceLayoutVersion`, `InvoiceBlockInterface`), rendering (`InvoiceRendererInterface`) and,
   later in 0.8, Peppol delivery. It is a money context: loaded only with `commerce.enabled`, stable from the release
   that ships it.
2. **`Invoicing` depends on `Ordering`, never the other way.** It reads orders, refunds and shop settings and reacts
   to `OrderPaidEvent` and `OrderRefundedEvent`. Where `Ordering` needs to know about invoices, it declares a port in
   its own Application layer that `Invoicing` implements: `OrderDocumentsInterface::hasInvoice()` for undoing an
   offline payment. `Ordering` keeps working without `Invoicing` registered (invoices switched off).
3. **`Payment` no longer knows invoices.** The answer to *Send an invoice?* moves from `PaymentSettings` to a per-form
   setting of `Invoicing`, stored in `hive_form_invoice_settings` and edited by the same `InvoiceSection` on the
   *Payment* tab. The documents block in the inbox becomes an `Invoicing` detail contributor.
4. **The shop settings stay in `Ordering`.** They are one record and one screen; invoice numbering format, IBAN and
   payment term stay part of it. `Invoicing` reads them through `ShopSettingsRepositoryInterface`.
5. **The PDF is laid out from zones and blocks** as defined in `docs/developer/invoices/`: a fixed A4 frame with
   named zones, blocks registered with `#[AsInvoiceBlock]`, required blocks for what the law asks, immutable layout
   versions, and every invoice bound to the version it was issued with. One layout per installation in 0.8.
6. **Every moved `@api` type keeps its name and changes namespace** from `Yiggle\Hive\Ordering\…` to
   `Yiggle\Hive\Invoicing\…`. UPGRADE.md lists each one; the Rector set renames them.

```mermaid
flowchart LR
    Payment --> Ordering
    Invoicing --> Ordering
    Invoicing --> Tax
    Ordering -. "port: OrderDocumentsInterface" .-> Invoicing
```

## Consequences

*Positive.* `Ordering` returns to orders, refunds and the shop; invoices change in one place. `Payment` sheds a
setting it never used itself. The Peppol work lands in a context that already owns the document. A host can
replace the renderer, add blocks or turn invoices off without touching order code.

*Negative.* Hosts that use `InvoiceInterface`, `InvoiceRendererInterface`, `InvoiceIssuedEvent`,
`CreditNoteIssuedEvent`, `InvoiceMode` or `RenderedInvoice` rename imports, one release after these became stable.
The 0.8 migration moves `invoice_mode` to a new table. An override of the 0.7 invoice template is replaced by block
templates.

## Alternatives considered

- **Keep invoices in `Ordering`.** No break, but the largest money context grows by layouts, blocks and Peppol, and
  `Payment` keeps storing an invoice setting.
- **Move invoices after 1.0.** A namespace move after 1.0 needs a major release; the cost only grows with every host.
- **Layouts as free-form templates edited in the admin.** Editors would need Twig and could remove what the law asks.
- **A layout per form in 0.8.** No seller asked for it; the tables allow it later without a break.

## Affected contexts

`Invoicing` (new), `Ordering` (loses invoices, gains `OrderDocumentsInterface`), `Payment` (loses `InvoiceMode`
and the documents block), `Tax` (read by `Invoicing`).

## Enforcement

`deptrac.php` adds `Invoicing` as a money context that may use `Ordering`, `Tax` and the core, and no rule that lets
`Ordering` or `Payment` use `Invoicing`. `PublicApiTest` keeps the moved types `@api`. A unit test of
`InvoiceLayoutVersion` covers the layout rules; `MySqlMigrationTest` covers the migration.
