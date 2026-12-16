# Invoices: the page and its zones

> **Status:** definitions for 0.8, approved 2026-12-16 ([ADR 046](../../adr/046-invoices-get-their-own-context.md)).

An invoice is an A4 page in portrait (210 × 297 mm) with margins of 20 mm left and right and 15 mm top and bottom.
Long invoices flow onto more pages; the header and footer repeat on every page, the address window and invoice
details only appear on the first.

## Zones

```
┌──────────────────────────────────────────────┐
│  header-left              header-right       │  15–40 mm
│                                              │
│  address-window           details            │  45–90 mm
│                                              │
│  body                                        │  from 100 mm, flows
│                                              │
│                           totals             │  after the body
│  notes                                       │  after the totals
│                                              │
│  footer                                      │  last 20 mm of every page
└──────────────────────────────────────────────┘
```

| Zone (`InvoiceZone`) | Place | Repeats | Holds |
|----------------------|-------|---------|-------|
| `HeaderLeft` | top left, 15–40 mm | every page | logo, seller name |
| `HeaderRight` | top right, 15–40 mm | every page | seller details, document title |
| `AddressWindow` | 20 mm from the left, 45 mm from the top, 85 × 45 mm | first page | buyer address |
| `Details` | right of the window, 45–90 mm | first page | number, date, credited invoice, buyer reference |
| `Body` | full width from 100 mm | flows | lines |
| `Totals` | right half, after the body | once | subtotal, VAT per rate, total |
| `Notes` | full width, after the totals | once | reverse-charge note, free text, payment details |
| `Footer` | last 20 mm | every page | footer text, page number |

The address window follows the position of DIN 5008 form B, which fits the left-window envelopes sold in the
Netherlands and Belgium (C5/6 and DL). A buyer address set there is readable through the window when the page is
folded in three.

## What may go where

| Block | Allowed zones | Required |
|-------|---------------|----------|
| Logo | `HeaderLeft`, `HeaderRight` | no |
| Document title | `HeaderLeft`, `HeaderRight`, `Details` | yes |
| Seller details | `HeaderLeft`, `HeaderRight`, `Footer` | yes |
| Buyer address | `AddressWindow`, `Details` | yes |
| Invoice details | `Details`, `HeaderRight` | yes |
| Lines | `Body` | yes |
| Totals | `Totals` | yes |
| Reverse-charge note | `Notes` | yes, shown only when the invoice is reverse charged |
| Free text | `Notes`, `Footer` | no |
| Payment details | `Notes`, `Footer` | no |
| Page number | `Footer`, `HeaderRight` | no |

A zone may hold several blocks, shown in the editor's order. A zone may stay empty, except where a required block
can only go there (`Body`, `Totals`, `Notes`).

## Rendering

The renderer turns a layout version and an invoice snapshot into HTML, and the HTML into a PDF with dompdf. Each
block renders through its own Twig template, `@YiggleHive/invoicing/blocks/<key>.html.twig`, which a host overrides
like any bundle template. The page and zone frame is the bundle's; hosts change the look through the style and the
block templates, not through the frame.

dompdf reads no remote files: fonts and the logo come from the bundle and the layout version, never from a URL.
