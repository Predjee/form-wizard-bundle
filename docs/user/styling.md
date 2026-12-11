# Styling

> **Who is this for:** site builders who make the form look like the rest of their site.
> **What you will know:** which colours and sizes you can change, how your CSS wins over the bundle's, and what stays
> stable when you upgrade.

The bundle's stylesheet `assets/styles/hive.css` is optional. Load it for the default look, then change that look
with a few CSS custom properties (tokens). If you use a CSS framework instead, leave the stylesheet out and add your
framework's classes per element with `theme.classes` (see [Configuration](configuration.md)).

## Change the look with tokens

Set the tokens in your own stylesheet:

```css
:root {
    --hive-primary: #0057b8;
    --hive-primary-dark: #00458f;
    --hive-primary-soft: rgba(0, 87, 184, 0.12);
    --hive-radius-md: 6px;
}
```

To change one form only, set them on an element around it instead of `:root`.

| Token | Default | What it changes |
|---|---|---|
| `--hive-bg` | `#f8fafc` | Background behind the form and of the payment pages |
| `--hive-card` | `#ffffff` | Background of the form card, fields and choice cards |
| `--hive-text` | `#0f172a` | Text colour |
| `--hive-muted` | `#64748b` | Secondary text: help, step count, receipt headings |
| `--hive-border` | `#e2e8f0` | Borders and dividers, open progress segments |
| `--hive-primary` | `#a3c644` | Main buttons, progress, selected choices, totals |
| `--hive-primary-dark` | `#8fb134` | Main button when hovered |
| `--hive-primary-soft` | `rgba(163, 198, 68, 0.12)` | Background of a selected or hovered choice |
| `--hive-primary-text` | `#4d7c0f` | Text in the primary colour: current step number, mobile total |
| `--hive-on-primary` | `#0f172a` | Text on a `--hive-primary` background, such as the main button |
| `--hive-danger` | `#be123c` | Error text and the remove buttons |
| `--hive-danger-bg` | `rgba(190, 18, 60, 0.08)` | Background of error messages |
| `--hive-danger-border` | `rgba(190, 18, 60, 0.25)` | Border of error messages |
| `--hive-radius-xl` | `24px` | Corners of the form card |
| `--hive-radius-lg` | `16px` | Corners of repeated groups, the summary and the payment page card |
| `--hive-radius-md` | `12px` | Corners of fields, buttons and choice cards |
| `--hive-shadow-lg` | `0 20px 25px -5px rgba(0, 0, 0, 0.05)` | Shadow of the form card |
| `--hive-target-min` | `24px` | Smallest height of a button or link, so it is easy to tap |

`--hive-radius`, `--hive-gap` and `--hive-padding` are defined for older overrides but no rule uses them; setting them
changes nothing.

Text needs a contrast of at least 4.5:1 against its background (WCAG 2.2 AA). When you change `--hive-primary`, check
`--hive-on-primary` against it and `--hive-primary-text` against white; the defaults pass.

## Order summary

The cost overview next to the form, on the payment page and after sending uses the same tokens:

| Token | Used for |
|---|---|
| `--hive-text`, `--hive-muted` | Lines and totals; subtotal, VAT lines and the reverse-charge note |
| `--hive-border` | Dividers between lines, groups and the total; border of a message |
| `--hive-primary-text` | Discount lines |
| `--hive-bg` | Background of a message such as "A price changed" |
| `--hive-danger`, `--hive-danger-bg`, `--hive-danger-border` | Messages the visitor must act on: sold out, VAT number not valid |
| `--hive-radius-md` | Corners of a message |

To change its wording or layout, override one of its Twig blocks (`order_summary_lines`, `order_summary_tax_lines`,
`order_summary_total` and others); the list is in
[Templates and styling](../developer/extending/templates.md#order-summary).

## Your CSS wins

The stylesheet sits in three cascade layers, `yiggle.tokens`, `yiggle.base` and `yiggle.components`. CSS outside a
layer always wins over CSS inside one, so a rule like `.hive-btn-primary { border-radius: 0; }` in your own stylesheet
works without `!important` or long selectors. If your site puts its own CSS in layers too, declare the order once,
before any stylesheet loads, with yours last:

```css
@layer yiggle.tokens, yiggle.base, yiggle.components, site;
```

## What stays stable

The tokens in the table above and the `hive-*` classes listed in
[Templates and styling](../developer/extending/templates.md#element-keys-and-hook-classes) are covered by the backward
compatibility promise: a minor release only adds to them. Other selectors in the stylesheet, such as which element a
rule targets, can change in any release, so style the `hive-*` classes and set tokens instead of copying the bundle's
selectors.

## Built in

- Visitors who ask their system for less motion get no transitions or animations.
- Buttons and links are at least `--hive-target-min` high.
- Screen readers hear the new total when the receipt changes; the amounts use equal-width digits, so the receipt
  does not jump.
- Amounts are formatted on the server in the form's language, so a Dutch form shows `€ 12,50` and an English one
  `€12.50`.
- The stylesheet and the bundle's scripts need no inline styles or scripts, so they work under a strict
  Content Security Policy.
