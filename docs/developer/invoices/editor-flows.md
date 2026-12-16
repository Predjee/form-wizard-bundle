# Invoices: editor flows

> **Status:** definitions for 0.8, approved 2026-12-16 ([ADR 046](../../adr/046-invoices-get-their-own-context.md)).

The invoice layout is a shop setting: one look for every invoice of the installation. It sits in the shop settings
menu as **Invoice layout** (*Factuuropmaak*) and needs the shop settings permission: view to look, edit to change.

## The screen

```
┌ Invoice layout ─────────────────────────────────────────────────┐
│ ┌ A4 page ─────────────────────┐  ┌ Panel ────────────────────┐ │
│ │ [Logo]        [Title][Seller]│  │ Look | Blocks | Selected  │ │
│ │                              │  │                           │ │
│ │ [Buyer]       [Details]      │  │ accent colour, font,      │ │
│ │                              │  │ logo, footer text         │ │
│ │ [Lines ...................]  │  │                           │ │
│ │                    [Totals]  │  │                           │ │
│ │ [Free text]                  │  │                           │ │
│ │ [Footer ..................]  │  │                           │ │
│ └──────────────────────────────┘  └───────────────────────────┘ │
│                                   [Preview]  [Save]             │
└─────────────────────────────────────────────────────────────────┘
```

The page shows the zones with their blocks, drawn from a sample invoice so the editor sees real-looking content. It is
built from the shared admin components (`assets/admin/shared/ui`) in the Yiggle Hive look, like the form builder.

## Tasks

### Give invoices our look

1. Open *Invoice layout*. The page shows the current layout, the panel opens on *Look*.
2. Upload a logo, pick an accent colour and a font, type a footer text in each language.
3. An accent colour that is too light is refused with the reason next to the field.
4. **Preview** opens the sample invoice as PDF in a new tab. **Save** makes a new version; *Version 4, saved today*
   shows under the title.

### Add or move a block

1. In *Blocks*, the palette lists the blocks that are not on the page yet, by name.
2. Choose one, then a zone: only zones that allow the block are offered.
3. On the page, a block moves up, down or to another allowed zone with its buttons or the keyboard; a required block
   shows *Required* and has no remove button.

### Change what a block shows

1. Select a block on the page; *Selected* shows its settings, such as the text of *Free text* in each language.
2. A required block offers only settings that never hide what the law asks.

### Choose how lines show

In *Look*, *Lines shown as*: **Every line** or **Grouped**. The preview shows the difference with the sample
invoice's repeated tickets.

### Know what an issued invoice looks like

Issued invoices keep the version they were issued with. *Versions* lists every version with its date and who saved it,
and how many invoices use it; opening one shows its preview, read-only. A version cannot be edited or deleted.

## What the editor never sees

No zone coordinates, no Twig, no CSS, no block keys. A block a host registered shows with its own label; a block that
is no longer installed shows as *Unavailable block* on old versions only.
