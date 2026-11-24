# Extension Points

The Yiggle Form Wizard Bundle is designed to be extensible without modifying core code. Developers can extend the system through Field Types, Payment Providers, Notifications, and Events.

---

## Field Types

Field types define how input is collected and processed. Register a field type using the `#[AsWizardFieldType]` attribute. Your class must implement the `WizardFieldTypeHandlerInterface`.

**Example:**

```php
#[AsWizardFieldType]
final class MyFieldTypeHandler implements WizardFieldTypeHandlerInterface
{
    public function getKey(): string
    {
        return 'my_type';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Build Symfony form field
    }
}
```

**Use cases:**
- Custom input components
- Dynamic participant lists
- Advanced validation

---

## Payment Providers

Payment providers integrate external PSP systems. Implement the `PaymentProviderInterface` and use the `#[AsPaymentProvider]` attribute.

**Example:**

```php
#[AsPaymentProvider(alias: 'acme')]
final class AcmeProvider implements PaymentProviderInterface
{
    public function getAlias(): string
    {
        return 'acme';
    }

    public function startPayment(WizardSubmission $submission): ?string
    {
        return 'https://checkout.example';
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        // Query PSP
    }
}
```

---

## Notifications

Notifications allow integrations with external systems. Register a notifier using the tag: `yiggle_form_wizard.wizard_notifier`.

**Use cases:**
- Email confirmations
- CRM integrations
- Webhook triggers

---

## Events

The bundle dispatches standard Symfony events throughout the wizard lifecycle:

| Event | Description |
|-------|-------------|
| `WizardSubmissionCreatedEvent` | Dispatched when a user starts a new wizard. |
| `WizardPaymentInitiatedEvent` | Dispatched when the user is redirected to a PSP. |
| `WizardPaymentFailedEvent` | Dispatched if a payment transaction fails. |
| `WizardSubmissionCompletedEvent` | Dispatched when the wizard is fully finished. |

These allow developers to hook into the lifecycle without modifying the core bundle.


## Styling and markup contract

The bundle does not depend on a CSS framework. Templates render semantic HTML with stable `yw-*` hook classes; how it looks is up to the host:

1. **Class map (recommended).** Add your framework's classes per element; they are appended to the hook classes:

   ```yaml
   yiggle_form_wizard:
       theme:
           classes:
               field: 'flex flex-col gap-1.5'
               input: 'w-full rounded-md border border-border px-3 py-2'
               button_primary: 'btn btn-primary'
               width_6: 'md:col-span-6'      # width_1 … width_12 for the 12-column field grid
           heading_level: 2                  # step title <h2>, sub headings h3, h4
           page_template: 'base.html.twig'   # stand-alone pages (payment retry) render in its "body" block
   ```

   With Tailwind, let it scan the config file and the bundle templates, e.g. `@source "../../config/packages/yiggle_form_wizard.yaml";` and `@source "../../vendor/yiggle/form-wizard-bundle/templates";`.
2. **Bundle stylesheet.** `assets/styles/form_wizard.css` styles the hook classes with CSS custom properties (`--yw-primary`, `--yw-radius`, …). Import it only if you want the default look.
3. **Override small parts.** Override one partial or one form-theme block in `templates/bundles/YiggleFormWizardBundle/…` instead of copying everything (list below).

### Templates and blocks

| Template | Purpose |
|---|---|
| `components/wizard/_widget.html.twig` / `_widget_inner.html.twig` | Turbo frame and state switch (form, success, payment result) |
| `components/wizard/variants/card.html.twig`, `inline.html.twig` | Layout of the form; build your own with `form_start(form, { attr: yw_form_attributes(wizardId) })` |
| `components/wizard/_header.html.twig` | Progress segments and stepper |
| `components/wizard/_step_intro.html.twig` | Step title (`yw_heading()`) and instruction |
| `components/wizard/_fields.html.twig` | Field grid of the current step |
| `components/wizard/_actions.html.twig` | Back / next / finish / reset buttons |
| `components/wizard/_sidebar.html.twig`, `_receipt.html.twig`, `_receipt_mobile.html.twig` | Receipt (one partial for sidebar, mobile `<details>` and streams) |
| `components/wizard/_success.html.twig`, `_payment_result.html.twig`, `_summary_details.html.twig` | End states |
| `form/wizard_theme.html.twig` | Form theme; blocks `form_row`, `form_label`, `form_label_content`, `form_help`, `form_errors`, `choice_row`, `choice_widget_expanded`, `checkbox_row`, `wizard_repeatable_group_row`, `yw_repeatable_row`, `wizard_content_block_row`, `wizard_file_upload_row`, `yw_width`, `yw_describedby` |
| `payment/retry.html.twig` | Pay-again page, extends `theme.page_template` |
| `emails/wizard_mail.html.twig`, `.txt.twig` | Mail (see *Mail design tokens*) |

### Twig functions

- `yw_class(element, extra = '')` – hook class(es) + configured classes + `extra`.
- `yw_width_class(width)` – `yw-col-N` + `classes.width_N`.
- `yw_heading(offset = 0)` – `h2` (or the configured level) plus offset.
- `yw_form_attributes(wizardId, attr = {})` – Stimulus wiring of the form.
- `yw_page_template()` – configured page template or null.

### JavaScript contract (keep these when you override)

- Every field row has class `yw-field`; required checkbox/radio groups are `fieldset.yw-field[data-required-group]`.
- Every field has an error container `.yw-errors` with id `{id}_errors`, also when empty; live validation streams `update` it.
- Visibility rules use `data-yw-condition*` / `data-yw-option-condition` on rows and options; a choice input sits inside its `<label>`.
- Repeatable groups use `data-controller="yw-repeatable"` and `data-yw-repeatable-*` targets.
- Receipt containers: `#wizard-receipt-container`, `#wizard-receipt-container-mobile`, `#wizard-receipt-mobile-body`.
- Live validation listens to every `input`, `select` and `textarea` inside `.yw-field`, so your own input classes are fine.

### Element keys and hook classes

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

## Mail design tokens

Mails need inline styles, so the template takes every color, the font and the radii from tokens instead of a stylesheet. Set them to your design system:

```yaml
yiggle_form_wizard:
    mail:
        brand_color: '#a3c644'      # top bar, button, links (per form overridable in the admin)
        theme:
            text: '#0f172a'
            body: '#475569'
            muted: '#64748b'
            subtle: '#94a3b8'
            border: '#e2e8f0'
            border_strong: '#cbd5e1'
            background: '#f8fafc'
            surface: '#ffffff'
            on_brand: '#ffffff'
            font_family: 'Inter, Arial, sans-serif'
            radius_lg: 16
            radius_md: 10
            radius_sm: 6
```

Only hex colors, plain font names and pixel radii (0–40) are accepted; anything else falls back to the default. Templates get them as `branding.theme`.
