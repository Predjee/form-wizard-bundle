# Templates and styling

> **Who is this for:** developers who make the wizard match their site's design system or change its markup.
> **What you will know:** the class map, which templates and blocks to override, the Twig functions, and the markup the JavaScript relies on.

The bundle does not depend on a CSS framework. Templates render semantic HTML with stable `yw-*` hook classes; how it looks is up to the host:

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
2. **Bundle stylesheet.** `assets/styles/form_wizard.css` styles the hook classes with CSS custom properties (`--yw-primary`, `--yw-radius-md`, …) inside the cascade layers `yiggle.tokens`, `yiggle.base` and `yiggle.components`, so unlayered host CSS wins without extra specificity. Import it only if you want the default look; the tokens are listed in [Styling](../../user/styling.md).
3. **Override small parts.** Override one partial or one form-theme block in `templates/bundles/YiggleHiveBundle/…` instead of copying everything (list below).

## Templates and blocks

| Template | Purpose |
|---|---|
| `submission/wizard/_widget.html.twig` / `_widget_inner.html.twig` | Turbo frame and state switch (form, success, payment result) |
| `submission/wizard/variants/card.html.twig`, `inline.html.twig` | Layout of the form; build your own with `form_start(form, { attr: hive_form_attributes(wizardId) })` |
| `submission/wizard/_header.html.twig` | Progress segments and stepper |
| `submission/wizard/_step_intro.html.twig` | Step title (`hive_heading()`) and instruction |
| `submission/wizard/_error_summary.html.twig` | List of the step's errors after a failed validation, each linked to its field |
| `submission/wizard/_fields.html.twig` | Field grid of the current step |
| `submission/wizard/_actions.html.twig` | Back / next / finish / reset buttons |
| `submission/wizard/_sidebar.html.twig`; `pricing/wizard/_receipt.html.twig`, `_receipt_mobile.html.twig` | Receipt of a form in progress (sidebar, mobile `<details>` and streams); renders the order summary |
| `pricing/order_summary/_order_summary.html.twig` | Order summary, see [Order summary](#order-summary) |
| `submission/wizard/_success.html.twig`, `_summary_details.html.twig`; `payment/wizard/_payment_result.html.twig` | End states |
| `submission/form/wizard_theme.html.twig` | Form theme; blocks `form_row`, `form_label`, `form_label_content`, `form_widget_simple`, `textarea_widget`, `choice_widget_collapsed`, `form_help`, `form_errors`, `choice_row`, `choice_widget_expanded`, `checkbox_row`, `wizard_repeatable_group_row`, `yw_repeatable_row`, `wizard_content_block_row`, `wizard_file_upload_row`, `yw_width`, `yw_describedby`, `yw_condition_row_attributes` |
| `payment/retry.html.twig` | Pay-again page, extends `theme.page_template` |
| `shared/pages/_standalone.html.twig` | Page used when no `theme.page_template` is set; blocks `title`, `stylesheets`, `body` |
| `notification/mail/wizard_mail.html.twig`, `.txt.twig` | Mail, see [Mails](mails.md) |

The templates, the form-theme blocks and the Twig functions on this page, the [JavaScript contract](#javascript-contract-keep-these-when-you-override)
and the hook classes are an extension point under the backward compatibility promise
([ADR 020](../../adr/020-frontend-contract.md) rule 10): a minor release does not rename or remove them. The markup
inside a template is not covered, so an override can still need a change after an upgrade.

Website templates must work under `script-src 'self'; style-src 'self'`: keep inline `<script>`, `style` attributes
and `on…` handlers out of your overrides and use a Stimulus controller instead.

## Twig functions

- `hive_class(element, extra = '')` – hook class(es) + configured classes + `extra`.
- `hive_width_class(width)` – `yw-col-N` + `classes.width_N`.
- `hive_heading(offset = 0)` – `h2` (or the configured level) plus offset.
- `hive_form_attributes(wizardId, attr = {})` – Stimulus wiring of the form.
- `hive_page_template()` – configured page template or null.
- `hive_form_locale(wizard)` – the form's language, for `hive_money(currency, locale)`.
- `amountMinor|hive_money(currency, locale = null)` – an amount in minor units with its currency's decimals:
  `€ 12,50`, `¥1,500`, `KWD 1.250`. Use it instead of `(amount / 100)|format_currency(...)`.
- `hive_order_notices(wizard, receipt)` – the messages the order summary shows (commerce only).

## Order summary

`pricing/order_summary/_order_summary.html.twig` renders what an order costs on the receipt step, the payment retry
page and the success page. It takes `receipt`, `locale` (the form's, from `hive_form_locale(wizard)`), `notices` (a
list of `OrderSummaryNotice`) `compact` (no title and no total, for the mobile bar) and `showTitle` (false when the page has its own heading). Everything is rendered on the
server, so it works without JavaScript; Turbo Streams replace it when an answer changes the price.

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
| `order_summary_subtotal` | Subtotal excluding tax |
| `order_summary_tax_lines` | VAT per rate; "VAT reverse-charged" instead of 0 % for reverse charge |
| `order_summary_reverse_charge` | The note under the VAT lines when VAT is reverse-charged |
| `order_summary_total` | The total (not in compact mode) |

The block names and the variables are covered by the backward compatibility promise like the templates above. A
sold-out message carries `data-yw-error-summary` and `tabindex="-1"`, so focus moves to it after a step render; keep
both in an override. Other messages use `role="status"` or `role="alert"`.

Editor HTML (success message, step instruction, mail introduction) is stored as entered. In an overridden template,
render it with `{{ value|sanitize_html('yiggle_hive.admin_html') }}` and never with `raw`; submitted answers
stay auto-escaped.

## JavaScript contract (keep these when you override)

- Every field row has class `yw-field`; required checkbox/radio groups are `fieldset.yw-field[data-required-group]`.
- Every field has an error container `.yw-errors` with id `{id}_errors`, also when empty; live validation streams `update` it.
- Visibility rules use `data-yw-condition*` / `data-yw-option-condition` on rows and options; a choice input sits inside its `<label>`.
- The step overview follows visibility rules live through `header[data-yw-stepper]`: segments and stepper items carry `data-yw-step`, later conditional steps `data-yw-step-condition` (rendered `hidden` while skipped), step numbers sit in `[data-yw-step-number]` and the total in `[data-yw-stepper-total]`. An overridden `_header.html.twig` without these attributes keeps the overview static until the next step.
- `_widget.html.twig` wraps the Turbo frame in the `step-focus` controller with an `aria-live` announcer next to the frame. After a frame render focus moves to the first shown `[data-yw-error-summary]` (the step's errors or a sold-out item), otherwise to the step heading `[data-yw-step-heading]` (`tabindex="-1"`), whose `data-yw-step-announcement` ("Step 2 of 3: title") is announced. Keep both attributes and `tabindex="-1"` in an overridden `_step_intro.html.twig` or `_error_summary.html.twig`.
- Repeatable groups use `data-controller="yw-repeatable"` and `data-yw-repeatable-*` targets.
- Receipt containers: `#wizard-receipt-container`, `#wizard-receipt-container-mobile`, `#wizard-receipt-mobile-body`, and the visually hidden `#wizard-receipt-announcer` (`aria-live="polite"`) that tells screen readers the new total. Keep it outside elements hidden by a media query, as `_sidebar.html.twig` does.
- Live validation listens to every `input`, `select` and `textarea` inside `.yw-field`, so your own input classes are fine.

## Element keys and hook classes

| Element | Hook classes |
|---|---|
| `shell` | `yw-shell` |
| `card` | `yw-card` |
| `inline` | `yw-inline` |
| `header` | `yw-header` |
| `progress` | `yw-progress` |
| `progress_bar` | `yw-progress-track` |
| `progress_segment` | `yw-progress-segment` |
| `progress_segment_done` | `yw-progress-segment is-done` |
| `progress_label` | `yw-progress-meta` |
| `stepper` | `yw-stepper` |
| `step` | `yw-stepper-item` |
| `step_current` | `yw-stepper-item is-current` |
| `step_done` | `yw-stepper-item is-done` |
| `step_marker` | `yw-stepper-dot` |
| `step_label` | `yw-stepper-label` |
| `layout` | `yw-layout` |
| `layout_with_receipt` | `yw-layout yw-has-receipt` |
| `main` | `yw-main` |
| `title` | `yw-title` |
| `lead` | `yw-lead` |
| `fields` | `yw-field-grid` |
| `field` | `yw-field` |
| `fieldset` | `yw-field yw-fieldset` |
| `label` | `yw-label` |
| `legend` | `yw-label yw-legend` |
| `required` | `yw-required` |
| `control` | `yw-control` |
| `input` | `yw-input` |
| `select` | `yw-input yw-select` |
| `textarea` | `yw-input yw-textarea` |
| `help` | `yw-help` |
| `errors` | `yw-errors` |
| `error` | `yw-error` |
| `error_summary` | `yw-error-summary` |
| `error_summary_title` | `yw-error-summary-title` |
| `error_summary_list` | `yw-error-summary-list` |
| `error_summary_item` | `yw-error-summary-item` |
| `choices` | `yw-selection-cards-container` |
| `choice` | `yw-selection-card` |
| `choice_input` | `yw-selection-input` |
| `choice_label` | `yw-selection-label` |
| `actions` | `yw-actions` |
| `actions_start` | `yw-actions-left` |
| `actions_end` | `yw-actions-right` |
| `button_primary` | `yw-btn yw-btn-primary` |
| `button_secondary` | `yw-btn yw-btn-secondary` |
| `button_link` | `yw-btn-link-muted` |
| `reset` | `yw-reset-wrapper` |
| `repeatable` | `yw-repeatable-field` |
| `repeatable_group` | `yw-repeatable-group` |
| `repeatable_rows` | `yw-repeatable-container` |
| `repeatable_row` | `yw-repeatable-row` |
| `repeatable_row_head` | `yw-repeatable-row-head` |
| `repeatable_row_title` | `yw-repeatable-row-title` |
| `repeatable_actions` | `yw-repeatable-actions` |
| `button_add` | `yw-btn-add` |
| `button_remove` | `yw-btn yw-btn-link yw-btn-remove` |
| `upload` | `yw-file-upload` |
| `file_list` | `yw-file-list` |
| `file_name` | `yw-file-name` |
| `file_size` | `yw-file-size` |
| `file_remove` | `yw-file-remove` |
| `file_limit` | `yw-file-limit` |
| `content_block` | `yw-content-block` |
| `content_block_title` | `yw-content-block-title` |
| `content_block_image` | `yw-content-block-image` |
| `content_block_text` | `yw-content-block-text` |
| `aside` | `yw-aside` |
| `aside_card` | `yw-aside-card` |
| `receipt` | `yw-receipt` |
| `receipt_title` | `yw-receipt-title` |
| `receipt_empty` | `yw-receipt-empty` |
| `receipt_group` | `yw-receipt-group` |
| `receipt_group_title` | `yw-receipt-group-title` |
| `receipt_item_title` | `yw-receipt-group-item-title` |
| `receipt_lines` | `yw-receipt-lines` |
| `receipt_line` | `yw-receipt-line` |
| `receipt_line_description` | `yw-receipt-line-description` |
| `receipt_vat` | `yw-receipt-vat` |
| `receipt_total` | `yw-receipt-total` |
| `receipt_total_value` | `yw-receipt-total-value` |
| `order_summary` | `yw-order-summary` |
| `order_summary_notices` | `yw-order-summary-notices` |
| `order_summary_notice` | `yw-order-summary-notice` |
| `order_summary_notice_blocking` | `yw-order-summary-notice yw-order-summary-notice-blocking` |
| `order_summary_discount` | `yw-order-summary-discount` |
| `order_summary_note` | `yw-order-summary-note` |
| `receipt_mobile` | `yw-receipt-mobile` |
| `receipt_mobile_summary` | `yw-mobile-header` |
| `receipt_mobile_body` | `yw-mobile-body` |
| `captcha` | `yw-captcha` |
| `status` | `yw-success` |
| `status_card` | `yw-success-card` |
| `status_title` | `yw-success-title` |
| `status_text` | `yw-success-text` |
| `status_actions` | `yw-success-actions` |
| `summary` | `yw-success-summary` |
| `summary_body` | `yw-summary-body` |
| `summary_section` | `yw-summary-section` |
| `summary_title` | `yw-summary-group-title` |
| `summary_list` | `yw-summary-list` |
| `summary_row` | `yw-summary-row` |
| `summary_item` | `yw-summary-item` |
| `summary_item_title` | `yw-summary-item-label` |
| `summary_item_details` | `yw-summary-item-details` |
| `summary_badge` | `yw-summary-badge` |
| `summary_price` | `yw-summary-price` |
| `page` | `yw-page` |
| `page_card` | `yw-page-card` |
| `page_title` | `yw-page-title` |
| `page_amount` | `yw-page-amount` |
| `alert_error` | `yw-alert yw-alert-error` |
| `preview_banner` | `yw-preview-banner` |

Before you upgrade, compare your overrides with the bundle's templates: overrides are copies and drift over releases.
