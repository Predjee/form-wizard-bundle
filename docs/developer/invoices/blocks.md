# Invoices: blocks

> **Status:** definitions for 0.8, approved 2026-12-16 ([ADR 046](../../adr/046-invoices-get-their-own-context.md)).

A block shows one part of an invoice in a zone. The bundle ships the blocks a tax invoice needs; a host adds its own
with `#[AsInvoiceBlock]`.

## The contract

`InvoiceBlockInterface` (`@api`, `Invoicing\Application\Layout`):

| Method | Returns | Meaning |
|--------|---------|---------|
| `key()` (static) | `string` | Unique id, prefixed by its owner (`hive.lines`, `app.loyalty_points`). Stored in layout versions, so it never changes. |
| `label()` | `string` | Translation key (domain `admin`) the editor picks the block by. |
| `allowedZones()` | `list<InvoiceZone>` | Where the editor may place it. |
| `isRequired()` | `bool` | Required blocks cannot be removed from a layout. |
| `settings()` | `SettingsFields` | The block's settings, built like a settings section's fields. |
| `template()` | `string` | The Twig template that renders it. |
| `context(InvoiceDocument $document, array $settings)` | `array<string, mixed>` | The values its template receives. |

Register a block with `#[AsInvoiceBlock]`; autoconfiguration tags it. Two blocks with the same key fail the
container build. A layout version that names a block no longer registered still renders, without that block, and the
editor sees which block is missing.

A block receives the formatted `InvoiceDocument`, never the entities: it cannot run a query, and every amount it
shows is already formatted for the invoice's currency and language. Every value it shows comes from customer input
or settings, so its template escapes everything and never renders HTML from a value.

## Shipped blocks

| Key | Block | Settings |
|-----|-------|----------|
| `hive.logo` | Logo | size (small, medium, large) |
| `hive.document_title` | Document title | — |
| `hive.seller` | Seller details | which optional details show: chamber of commerce number, IBAN, e-mail |
| `hive.buyer_address` | Buyer address | — |
| `hive.invoice_details` | Invoice details | — |
| `hive.lines` | Lines | columns: unit price, VAT rate |
| `hive.totals` | Totals | — |
| `hive.reverse_charge_note` | Reverse-charge note | — |
| `hive.free_text` | Free text | the text, per language |
| `hive.payment_details` | Payment details | the text, per language; IBAN and payment term from the shop settings |
| `hive.page_number` | Page number | — |

## What a required block always shows

The required blocks together hold what Dutch and Belgian law ask of a tax invoice, so no layout can produce an invoice
that lacks one of these:

- the seller's name, address, VAT number (when they charge VAT) and chamber of commerce or enterprise number;
- the buyer's name and address, and for a business its VAT number;
- the document title, number and date, and for a credit note the invoice it corrects;
- every line with description, quantity, unit price and VAT rate;
- the amount without VAT and the VAT per rate, and the total;
- *VAT reverse-charged* when the customer accounts for the VAT.

A required block has no setting that hides one of these values.

## Not in 0.8

- **EPC payment QR code.** An invoice is issued once the order is paid, so there is never an amount left to pay with
  it. It comes back when invoices can be issued before payment.
- **Simplified invoices.** A full invoice is always valid, also below the simplified invoice threshold for consumers;
  a second format would only double the rules.
