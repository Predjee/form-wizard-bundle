# Invoices: model

> **Status:** definitions for 0.8, approved 2026-12-16 ([ADR 046](../../adr/046-invoices-get-their-own-context.md)).

## Tables

### `hive_invoice_layouts`

| Column | Type | Notes |
|--------|------|-------|
| `id` | `varchar(36)` | UUID v7 |
| `name` | `varchar(100)` | shown in the admin |
| `current_version_id` | `varchar(36)` | FK `hive_invoice_layout_versions.id`, set once the first version is saved |
| `updated_at` | `datetime_immutable` | |

0.8 has one layout per installation; the table allows more so a layout per form can follow without a schema change.

### `hive_invoice_layout_versions`

| Column | Type | Notes |
|--------|------|-------|
| `id` | `varchar(36)` | UUID v7 |
| `layout_id` | `varchar(36)` | FK `hive_invoice_layouts.id`, `ON DELETE RESTRICT` |
| `number` | `int` | 1, 2, 3 … per layout; unique together with `layout_id` |
| `definition` | `json` | zones with their block placements, body mode and style (below) |
| `logo` | `mediumblob` null | the logo itself, PNG or JPEG, at most 500 KB |
| `logo_type` | `varchar(20)` null | `image/png` or `image/jpeg` |
| `hash` | `char(64)` | SHA-256 of the definition and logo; saving an unchanged layout makes no new version |
| `created_at` | `datetime_immutable` | |
| `created_by` | `int` null | Sulu user id, for the activity log |

A version is never updated or deleted while an invoice refers to it.

The logo is copied into the version instead of pointing to a Sulu media item: replacing or deleting the media later
would otherwise change invoices that are already issued.

### `hive_invoices` (existing)

Gains `layout_version_id` (`varchar(36)`, FK `hive_invoice_layout_versions.id`, `ON DELETE RESTRICT`, not null).
Everything else stays as stored since 0.7.

### `hive_form_invoice_settings`

| Column | Type | Notes |
|--------|------|-------|
| `form_uuid` | `varchar(36)` | PK, FK `hive_forms.uuid`, `ON DELETE CASCADE` |
| `invoice_mode` | `varchar(20)` | `off` or `on_payment` |

The answer to *Send an invoice?* moves here from `hive_form_payment_settings.invoice_mode`, so the payment settings
no longer know invoices.

## The definition

```json
{
  "bodyMode": "every_line",
  "style": {
    "accentColor": "#B45309",
    "font": "sans",
    "footerText": { "en": "Thank you!", "nl": "Bedankt!" }
  },
  "zones": {
    "header_left": [{ "block": "hive.logo", "settings": { "size": "medium" } }],
    "header_right": [{ "block": "hive.document_title", "settings": {} }, { "block": "hive.seller", "settings": {} }]
  }
}
```

- **Body mode** (`InvoiceBodyMode`): `every_line` shows each order line; `grouped` adds lines with the same label,
  unit price and tax decision into one line with their summed quantity. Both add up to the same totals.
- **Style** (`InvoiceStyle`): an accent colour as a hex colour that reaches 4.5:1 against white (it colours headings
  and rules, and must stay readable as text); one of the two shipped fonts, `sans` (Inter) or `serif` (Source Serif 4),
  both under the SIL Open Font License; a footer text per language.
- **Texts per language**: free text, payment details and the footer hold one text per locale. An invoice renders in
  its form's language and falls back to the application's default locale when that text is empty.

## Rules

Checked on save by `InvoiceLayoutVersion`, whatever the admin sends:

- every required block is placed exactly once;
- every block sits in a zone it allows;
- every block key is registered (a missing block can only be kept from an older version, never added);
- the settings pass the block's own fields;
- the accent colour reaches 4.5:1 against white;
- the logo is a PNG or JPEG of at most 500 KB.

## Migration

The one 0.8 migration:

1. creates the three new tables;
2. creates the layout *Standard* with version 1, whose definition renders exactly the 0.7 invoice: no logo, the 0.7
   colours and font (DejaVu Sans), the blocks in the 0.7 order;
3. sets `layout_version_id` of every existing invoice to that version;
4. moves every form's `invoice_mode` into `hive_form_invoice_settings` and drops the column from
   `hive_form_payment_settings`;
5. drops `hive_submission_payment.return_url`, unused since 0.7.

A host that overrode `ordering/invoice/invoice.html.twig` moves its changes into block templates or the layout; the
UPGRADE step says how.
