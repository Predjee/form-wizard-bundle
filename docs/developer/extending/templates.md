# Templates and styling

> **Who is this for:** developers who make the form match their site's design system or change its markup.
> **What you will know:** the class map, which templates and blocks to override, the Twig functions, and the markup the JavaScript relies on.

The bundle does not depend on a CSS framework. Templates render semantic HTML with stable `hive-*` hook classes; how it looks is up to the host:

1. **Class map (recommended).** Add your framework's classes per element; they are appended to the hook classes:

   ```yaml
   yiggle_hive:
       theme:
           classes:
               field: 'flex flex-col gap-1.5'
               input: 'w-full rounded-md border border-border px-3 py-2'
               button_primary: 'btn btn-primary'
               width_6: 'md:col-span-6'      # width_1 … width_12 for the 12-column field grid
           heading_level: 2                  # step title <h2>, sub headings h3, h4
           page_template: 'base.html.twig'   # stand-alone pages (payment retry) render in its "body" block
   ```

   With Tailwind, let it scan the config file and the bundle templates, e.g. `@source "../../config/packages/yiggle_hive.yaml";` and `@source "../../vendor/yiggle/hive-bundle/templates";`.
2. **Bundle stylesheet.** `assets/styles/hive.css` styles the hook classes with CSS custom properties (`--hive-primary`, `--hive-radius-md`, …) inside the cascade layers `yiggle.tokens`, `yiggle.base` and `yiggle.components`, so unlayered host CSS wins without extra specificity. Import it only if you want the default look; the tokens are listed in [Styling](../../user/styling.md).
3. **Override small parts.** Override one partial or one form-theme block in `templates/bundles/YiggleHiveBundle/…` instead of copying everything (list below).

## Templates and blocks

| Template | Purpose |
|---|---|
| `submission/flow/_widget.html.twig` / `_widget_inner.html.twig` | Turbo frame and state switch (form, success, payment result) |
| `submission/flow/variants/card.html.twig`, `inline.html.twig` | Layout of the form; build your own with `form_start(form, { attr: hive_form_attributes(formId, {}, hive_shows_receipt(hiveForm)) })` |
| `submission/flow/_header.html.twig` | Progress segments and stepper |
| `submission/flow/_step_intro.html.twig` | Step title (`hive_heading()`) and instruction |
| `submission/flow/_error_summary.html.twig` | List of the step's errors after a failed validation, each linked to its field |
| `submission/flow/_fields.html.twig` | Field grid of the current step |
| `submission/flow/_actions.html.twig` | Back / next / finish / reset buttons |
| `submission/flow/_sidebar.html.twig`; `pricing/flow/_receipt.html.twig`, `_receipt_mobile.html.twig` | Receipt of a form in progress (sidebar, mobile `<details>` and streams); renders the order summary |
| `pricing/order_summary/_order_summary.html.twig` | Order summary, see [Order summary](#order-summary) |
| `submission/flow/_success.html.twig`, `_summary_details.html.twig`; `payment/flow/_payment_result.html.twig` | End states |
| `submission/flow/_answers.html.twig` | The visitor's answers per step on the thank-you step, when *Show a summary on the final step* is on; takes `answers` and `formId` |
| `submission/form/form_theme.html.twig` | Form theme; blocks `form_row`, `form_label`, `form_label_content`, `form_widget_simple`, `textarea_widget`, `choice_widget_collapsed`, `form_help`, `form_errors`, `choice_row`, `choice_widget_expanded`, `checkbox_row`, `hive_repeatable_group_row`, `hive_repeatable_row`, `hive_content_block_row`, `hive_file_upload_row`, `hive_width`, `hive_describedby`, `hive_condition_row_attributes` |
| `payment/retry.html.twig` | Pay-again page, extends `theme.page_template` |
| `submission/pages/form_flow_page.html.twig` | A step answered without Turbo (no JavaScript, or the finish button) as a page, extends `theme.page_template` |
| `shared/pages/_standalone.html.twig` | Page used when no `theme.page_template` is set, also for a step answered without Turbo; blocks `title`, `stylesheets` (the bundle's `hive.css` by default), `body` |
| `notification/mail/form_mail.html.twig`, `.txt.twig` | Mail, see [Mails](mails.md) |

The templates, the form-theme blocks and the Twig functions on this page, the [JavaScript contract](#javascript-contract-keep-these-when-you-override)
and the hook classes are an extension point under the backward compatibility promise
([ADR 020](../../adr/020-frontend-contract.md) rule 10): a minor release does not rename or remove them. The markup
inside a template is not covered, so an override can still need a change after an upgrade.

Website templates must work under `script-src 'self'; style-src 'self'`: keep inline `<script>`, `style` attributes
and `on…` handlers out of your overrides and use a Stimulus controller instead.

## Twig functions

- `hive_class(element, extra = '')` – hook class(es) + configured classes + `extra`.
- `hive_width_class(width)` – `hive-col-N` + `classes.width_N`.
- `hive_heading(offset = 0)` – `h2` (or the configured level) plus offset.
- `hive_form_attributes(formId, attr = {}, receipt = false)` – Stimulus wiring of the form; pass `receipt` as
  `hive_shows_receipt(hiveForm)`, so the live receipt is wired only where the form shows one.
- `hive_page_template()` – configured page template or null.
- `hive_form_locale(hiveForm)` – the form's language, for `hive_money(currency, locale)`.
- `amountMinor|hive_money(currency, locale = null)` – an amount in minor units with its currency's decimals:
  `€ 12,50`, `¥1,500`, `KWD 1.250`. Use it instead of `(amount / 100)|format_currency(...)`.
- `hive_order_notices(hiveForm, receipt)` – the messages the order summary shows (commerce only).
- `hive_tax_label(row, locale = null)` – the name of a tax breakdown row: `VAT 21%`, `VAT 19% (Germany)`,
  `VAT reverse-charged`, `VAT exempt`, in the regime's name for the tax.
- `hive_tax_included(row, currency, locale = null)` – a consumer's line under the total: `Including €2.10 VAT (21%)`.

## Order summary

`pricing/order_summary/_order_summary.html.twig` renders what an order costs on the receipt step, the payment retry
page and the success page. It takes `receipt`, `locale` (the form's, from `hive_form_locale(hiveForm)`), `notices` (a
list of `OrderSummaryNotice`) `compact` (no title and no total, for the mobile bar) and `showTitle` (false when the page has its own heading). Everything is rendered on the
server, so it works without JavaScript; Turbo Streams replace it when an answer changes the price.

`receipt.buyer` says who the receipt is for, which decides how it shows tax: `receipt.buyer.business` is true for a business (subtotal excluding tax,
tax per rate, total) and false for a consumer (total and the tax it includes). The bundle decides it from who the form
sells to and what the customer filled in; a template only reads it. The confirmation mail follows the same view.

The tax rows are already decided, so a template only shows them:

- `receipt.vatBreakdown` – every row, for a business: `row.taxMinor`, `row.netMinor`, `row.grossMinor`,
  `row.percentage`, `row.kind` (`rate`, `foreign_rate`, `reverse_charge`, `zero_rated`, `exempt`) and `row.jurisdiction`.
  Lines taxed alike share a row, as on the invoice.
- `receipt.taxIncludedRows` – the rows a consumer is told about: tax their prices include, and an exemption.
- `receipt.notesReverseCharge` – whether the reverse-charge note belongs under the rows.

Name a row with `hive_tax_label(row, locale)` or `hive_tax_included(row, currency, locale)`, never from its kind in
Twig, so the order summary, the mails, the admin and the invoice say the same.

To change one part, override the template and extend the original:

```twig
{# templates/bundles/YiggleHiveBundle/pricing/order_summary/_order_summary.html.twig #}
{% extends '@!YiggleHive/pricing/order_summary/_order_summary.html.twig' %}

{% block order_summary_reverse_charge %}
    <p class="{{ hive_class('order_summary_note') }}">Reverse charge, article 196 VAT Directive.</p>
{% endblock %}
```

| Block | Shows |
|---|---|
| `order_summary_title` | The heading (not in compact mode or with `showTitle: false`) |
| `order_summary_notices` | Messages: VAT number being checked, VAT number not valid, item sold out, price changed |
| `order_summary_lines` | The lines, grouped per repeated item, or the empty message |
| `order_summary_discount` | Discount lines, between the lines and the subtotal |
| `order_summary_subtotal` | Subtotal excluding tax (business view only) |
| `order_summary_tax_lines` | VAT per rate; "VAT reverse-charged" instead of 0 % on reverse charge (business view only) |
| `order_summary_reverse_charge` | The note under the VAT lines when VAT is reverse-charged |
| `order_summary_total` | The total (not in compact mode) |
| `order_summary_tax_included` | The VAT the total includes, one line per rate (consumer view only, not in compact mode) |

The block names and the variables are covered by the backward compatibility promise like the templates above. A
sold-out message carries `data-hive-error-summary` and `tabindex="-1"`, so focus moves to it after a step render; keep
both in an override. Other messages use `role="status"` or `role="alert"`.

Editor HTML (success message, step instruction, mail introduction) is stored as entered. In an overridden template,
render it with `{{ value|sanitize_html('yiggle_hive.admin_html') }}` and never with `raw`; submitted answers
stay auto-escaped.

## JavaScript contract (keep these when you override)

- Every field row has class `hive-field`; required checkbox/radio groups are `fieldset.hive-field[data-required-group]`.
- Every field has an error container `.hive-errors` with id `{id}_errors`, also when empty; live validation streams `update` it.
- Visibility rules use `data-hive-condition*` / `data-hive-option-condition` on rows and options; a choice input sits inside its `<label>`.
- The step overview follows visibility rules live through `header[data-hive-stepper]`: segments and stepper items carry `data-hive-step`, later conditional steps `data-hive-step-condition` (rendered `hidden` while skipped), step numbers sit in `[data-hive-step-number]` and the total in `[data-hive-stepper-total]`. An overridden `_header.html.twig` without these attributes keeps the overview static until the next step.
- `_widget.html.twig` wraps the Turbo frame in the `step-focus` controller with an `aria-live` announcer next to the frame. After a frame render focus moves to the first shown `[data-hive-error-summary]` (the step's errors or a sold-out item), otherwise to the step heading `[data-hive-step-heading]` (`tabindex="-1"`), whose `data-hive-step-announcement` ("Step 2 of 3: title") is announced. Keep both attributes and `tabindex="-1"` in an overridden `_step_intro.html.twig` or `_error_summary.html.twig`.
- Repeatable groups use `data-controller="hive-repeatable"` and `data-hive-repeatable-*` targets.
- Receipt containers: `#hive-receipt-container`, `#hive-receipt-container-mobile`, `#hive-receipt-mobile-body`, and the visually hidden `#hive-receipt-announcer` (`aria-live="polite"`) that tells screen readers the new total. Keep it outside elements hidden by a media query, as `_sidebar.html.twig` does.
- Live validation listens to every `input`, `select` and `textarea` inside `.hive-field`, so your own input classes are fine.

## Element keys and hook classes

| Element | Hook classes |
|---|---|
| `shell` | `hive-shell` |
| `card` | `hive-card` |
| `inline` | `hive-inline` |
| `header` | `hive-header` |
| `progress` | `hive-progress` |
| `progress_bar` | `hive-progress-track` |
| `progress_segment` | `hive-progress-segment` |
| `progress_segment_done` | `hive-progress-segment is-done` |
| `progress_label` | `hive-progress-meta` |
| `stepper` | `hive-stepper` |
| `step` | `hive-stepper-item` |
| `step_current` | `hive-stepper-item is-current` |
| `step_done` | `hive-stepper-item is-done` |
| `step_marker` | `hive-stepper-dot` |
| `step_label` | `hive-stepper-label` |
| `layout` | `hive-layout` |
| `layout_with_receipt` | `hive-layout hive-has-receipt` |
| `main` | `hive-main` |
| `title` | `hive-title` |
| `lead` | `hive-lead` |
| `fields` | `hive-field-grid` |
| `field` | `hive-field` |
| `fieldset` | `hive-field hive-fieldset` |
| `label` | `hive-label` |
| `legend` | `hive-label hive-legend` |
| `required` | `hive-required` |
| `control` | `hive-control` |
| `input` | `hive-input` |
| `select` | `hive-input hive-select` |
| `textarea` | `hive-input hive-textarea` |
| `help` | `hive-help` |
| `errors` | `hive-errors` |
| `error` | `hive-error` |
| `error_summary` | `hive-error-summary` |
| `error_summary_title` | `hive-error-summary-title` |
| `error_summary_list` | `hive-error-summary-list` |
| `error_summary_item` | `hive-error-summary-item` |
| `choices` | `hive-selection-cards-container` |
| `choice` | `hive-selection-card` |
| `choice_input` | `hive-selection-input` |
| `choice_label` | `hive-selection-label` |
| `actions` | `hive-actions` |
| `actions_start` | `hive-actions-left` |
| `actions_end` | `hive-actions-right` |
| `button_primary` | `hive-btn hive-btn-primary` |
| `button_secondary` | `hive-btn hive-btn-secondary` |
| `button_link` | `hive-btn-link-muted` |
| `reset` | `hive-reset-wrapper` |
| `repeatable` | `hive-repeatable-field` |
| `repeatable_group` | `hive-repeatable-group` |
| `repeatable_rows` | `hive-repeatable-container` |
| `repeatable_row` | `hive-repeatable-row` |
| `repeatable_row_head` | `hive-repeatable-row-head` |
| `repeatable_row_title` | `hive-repeatable-row-title` |
| `repeatable_actions` | `hive-repeatable-actions` |
| `button_add` | `hive-btn-add` |
| `button_remove` | `hive-btn hive-btn-link hive-btn-remove` |
| `upload` | `hive-file-upload` |
| `file_list` | `hive-file-list` |
| `file_name` | `hive-file-name` |
| `file_size` | `hive-file-size` |
| `file_remove` | `hive-file-remove` |
| `file_limit` | `hive-file-limit` |
| `content_block` | `hive-content-block` |
| `content_block_title` | `hive-content-block-title` |
| `content_block_image` | `hive-content-block-image` |
| `content_block_text` | `hive-content-block-text` |
| `aside` | `hive-aside` |
| `aside_card` | `hive-aside-card` |
| `receipt` | `hive-receipt` |
| `receipt_title` | `hive-receipt-title` |
| `receipt_empty` | `hive-receipt-empty` |
| `receipt_group` | `hive-receipt-group` |
| `receipt_group_title` | `hive-receipt-group-title` |
| `receipt_item_title` | `hive-receipt-group-item-title` |
| `receipt_lines` | `hive-receipt-lines` |
| `receipt_line` | `hive-receipt-line` |
| `receipt_line_description` | `hive-receipt-line-description` |
| `receipt_vat` | `hive-receipt-vat` |
| `receipt_total` | `hive-receipt-total` |
| `receipt_total_value` | `hive-receipt-total-value` |
| `receipt_tax_included` | `hive-receipt-tax-included` |
| `order_summary` | `hive-order-summary` |
| `order_summary_notices` | `hive-order-summary-notices` |
| `order_summary_notice` | `hive-order-summary-notice` |
| `order_summary_notice_blocking` | `hive-order-summary-notice hive-order-summary-notice-blocking` |
| `order_summary_discount` | `hive-order-summary-discount` |
| `order_summary_note` | `hive-order-summary-note` |
| `receipt_mobile` | `hive-receipt-mobile` |
| `receipt_mobile_summary` | `hive-mobile-header` |
| `receipt_mobile_body` | `hive-mobile-body` |
| `captcha` | `hive-captcha` |
| `status` | `hive-success` |
| `status_card` | `hive-success-card` |
| `status_title` | `hive-success-title` |
| `status_text` | `hive-success-text` |
| `status_actions` | `hive-success-actions` |
| `summary` | `hive-success-summary` |
| `summary_body` | `hive-summary-body` |
| `summary_section` | `hive-summary-section` |
| `summary_title` | `hive-summary-group-title` |
| `summary_list` | `hive-summary-list` |
| `summary_row` | `hive-summary-row` |
| `summary_item` | `hive-summary-item` |
| `summary_item_title` | `hive-summary-item-label` |
| `summary_item_details` | `hive-summary-item-details` |
| `summary_badge` | `hive-summary-badge` |
| `summary_price` | `hive-summary-price` |
| `answers` | `hive-answers` |
| `answers_step` | `hive-answers-step` |
| `answers_step_title` | `hive-answers-step-title` |
| `answers_list` | `hive-answers-list` |
| `answers_row` | `hive-answers-row` |
| `answers_entries` | `hive-answers-entries` |
| `answers_entry` | `hive-answers-entry` |
| `page` | `hive-page` |
| `page_card` | `hive-page-card` |
| `page_title` | `hive-page-title` |
| `page_amount` | `hive-page-amount` |
| `alert_error` | `hive-alert hive-alert-error` |
| `preview_banner` | `hive-preview-banner` |

Before you upgrade, compare your overrides with the bundle's templates: overrides are copies and drift over releases.
