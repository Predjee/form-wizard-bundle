# Invoices: glossary

> **Status:** definitions for 0.8, approved 2026-12-16 ([ADR 046](../../adr/046-invoices-get-their-own-context.md)).
> Names in `code` are the classes 0.8 introduces in the `Invoicing` context; they do not exist before that release.

Every later invoice change uses these words. The editor words are the admin labels in English and Dutch.

| Term | Class | Editor word (EN / NL) | Example |
|------|-------|-----------------------|---------|
| Invoice | `Invoice` | Invoice / Factuur | `2027-00042`, issued when the order was paid |
| Credit note | `Invoice` with `InvoiceType::CreditNote` | Credit note / Creditnota | `2027-00043`, correcting `2027-00042` |
| Document | `Invoice` | Document / Document | an invoice or a credit note |
| Layout | `InvoiceLayout` | Invoice layout / Factuuropmaak | the one layout of the installation |
| Layout version | `InvoiceLayoutVersion` | Version / Versie | version 3, saved on 2 March 2027 |
| Page | `InvoicePage` | Page / Pagina | A4 portrait with its zones |
| Zone | `InvoiceZone` | Area / Vlak | *Address window*, *Footer* |
| Block | `InvoiceBlockInterface` | Block / Blok | *Seller details*, *Free text* |
| Required block | `InvoiceBlockInterface::isRequired()` | Required / Verplicht | *Lines*: can be moved, never removed |
| Block settings | `InvoiceBlockPlacement::$settings` | Settings / Instellingen | the free text of a *Free text* block |
| Body mode | `InvoiceBodyMode` | Lines shown as / Regels tonen als | *Every line* or *Grouped* |
| Style | `InvoiceStyle` | Look / Uitstraling | logo, accent colour, font, footer text |
| Accent colour | `InvoiceStyle::$accentColor` | Accent colour / Accentkleur | `#B45309` |
| Sample invoice | `SampleInvoice` | Preview / Voorbeeld | a made-up invoice to check a layout before saving |
| Snapshot | the stored fields of `Invoice` | — | seller, customer, lines and VAT as at issue |

## Rules the words carry

- **An invoice is final.** Its snapshot never changes. Its layout version never changes either, so an invoice
  downloaded today looks the same in five years.
- **A layout version is immutable.** Saving a changed layout makes a new version; the previous one stays for the
  invoices issued with it.
- **A zone is a fixed area of the page.** The editor never places anything at free coordinates. A block goes into a
  zone that allows it, in an order the editor chooses.
- **A required block is what the law asks of a tax invoice.** The editor may move it between the zones that allow
  it and change its settings, never remove it.
- **The style is the look, not the content.** It never hides a required value; an accent colour that would make text
  unreadable is refused.
