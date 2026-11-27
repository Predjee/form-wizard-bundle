# Extension Points

The Yiggle Form Wizard Bundle is designed to be extensible without modifying core code. Developers can extend the system through Field Types, Payment Providers, own entity data and admin fields, Notifications, and Events.

---

## Field Types

Field types define how input is collected and processed. Register a field type with the `#[AsWizardFieldType('my_type')]` attribute; the key is stored with the answers, so do not change it later. Two services with the same key fail the container build. Your class must implement the `WizardFieldTypeHandlerInterface`.

**Example:**

```php
#[AsWizardFieldType('my_type')]
final class MyFieldTypeHandler implements WizardFieldTypeHandlerInterface
{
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
#[AsPaymentProvider('acme')]
final class AcmeProvider implements PaymentProviderInterface
{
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

## Own data on forms and submissions

The bundle ships default form and submission entities. To store your own data, **extend `BaseWizardForm` or
`BaseWizardSubmission`; do not implement `WizardFormInterface` or `WizardSubmissionInterface` yourself**. The base classes carry the
mapping, invariants and relations the bundle relies on.

```php
// src/Entity/WizardForm.php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;

#[ORM\Entity]
#[ORM\Table(name: 'fw_forms')] // keep the bundle table, add your columns to it
class WizardForm extends BaseWizardForm
{
    #[ORM\Column(name: 'cost_center', length: 32, nullable: true)]
    private ?string $costCenter = null;

    public function getCostCenter(): ?string { return $this->costCenter; }
    public function setCostCenter(?string $costCenter): void { $this->costCenter = $costCenter; }
}
```

Submissions work the same way with `Submission\Domain\Model\BaseWizardSubmission` and table `fw_submission`.

```yaml
# config/packages/yiggle_form_wizard.yaml
yiggle_form_wizard:
    objects:
        form:
            model: App\Entity\WizardForm
        submission:
            model: App\Entity\WizardSubmission
```

- The bundle resolves `WizardFormInterface` / `WizardSubmissionInterface` to your class for Doctrine and unmaps
  its own default entity, so only your class maps the table. Generate a migration for your columns.
- Create instances through `WizardFormFactoryInterface` / `WizardSubmissionFactoryInterface`, never with `new`
  on the bundle classes. Type-hint the interfaces; check `instanceof` your class where you need your fields.
- `objects.{form,submission}.repository` takes a service id implementing the repository interface, if you need
  your own queries. Extend the bundle repository rather than rewriting it.
- The default configuration needs no change and no migration.

### Own settings fields in the form admin

The form settings tab is the Sulu form `fw_form_details` (the email tab is `fw_form_email`). Sulu merges forms
with the same key, so add a form XML with that key in a directory Sulu reads; your items appear below the bundle
sections.

```yaml
# config/packages/sulu_admin.yaml
sulu_admin:
    forms:
        directories:
            - '%kernel.project_dir%/config/forms'
```

```xml
<!-- config/forms/fw_form_details.xml -->
<?xml version="1.0" ?>
<form xmlns="http://schemas.sulu.io/template/template"
      xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:schemaLocation="http://schemas.sulu.io/template/template http://schemas.sulu.io/template/form-1.0.xsd">
    <key>fw_form_details</key>
    <properties>
        <section name="accounting">
            <meta><title>Accounting</title></meta>
            <properties>
                <property name="costCenter" type="text_line" colspan="6">
                    <meta><title>Cost center</title></meta>
                </property>
            </properties>
        </section>
    </properties>
</form>
```

The form admin API reads and writes those fields through a `Form\Application\Admin\WizardFormAdminSectionInterface`
service (autoconfigured). `read()` returns fields merged into the form resource; `write()` takes them from the raw
payload, the caller flushes. Throw `InvalidWizardDefinition` for a readable 422.

```php
final readonly class CostCenterAdminSection implements WizardFormAdminSectionInterface
{
    public function read(WizardFormInterface $form): array
    {
        return ['costCenter' => $form instanceof WizardForm ? $form->getCostCenter() : null];
    }

    public function write(WizardFormInterface $form, array $payload): void
    {
        if ($form instanceof WizardForm && \array_key_exists('costCenter', $payload)) {
            $form->setCostCenter(\is_string($payload['costCenter']) && $payload['costCenter'] !== '' ? $payload['costCenter'] : null);
        }
    }
}
```

Clear the admin cache after adding the XML (`bin/adminconsole cache:clear`). The bundle tests run this setup in
`tests/Kernel/ExtendedModelTestKernel.php`.

### Own columns in the admin lists

Add values to the forms list with a `Form\Application\Admin\WizardFormListColumnInterface` service and to the
submissions list with a `Submission\Application\Admin\SubmissionListColumnInterface` service (both autoconfigured).
The submissions hook gets a whole page at once, so it can load its data in one query; it returns the fields per
submission uuid. Declare the matching `<property>` in a list XML with the key `fw_forms_list` or `fw_submissions_list`.

```php
final readonly class CostCenterListColumn implements WizardFormListColumnInterface
{
    public function columns(WizardFormInterface $form): array
    {
        return ['costCenter' => $form instanceof WizardForm ? $form->getCostCenter() : null];
    }
}
```

---

## Reacting to finished submissions

Listen to `WizardSubmissionCompletedEvent` (see [Events](#events)) for CRM integrations or other side
effects, or configure a webhook per form. The organisation and confirmation mails are sent by
`Mail\Application\Port\SubmissionMailerInterface`.

---

## Events

The bundle dispatches these events with Symfony's event dispatcher. All are `@api`, live in `<Context>/Domain/Event`
and are dispatched synchronously, after the state they describe is saved ([ADR 002](adr/002-domain-events.md)).

| Event | Dispatched | Payload |
|-------|------------|---------|
| `Submission\Domain\Event\WizardSubmissionCreatedEvent` | Once per submission, right after it is stored; before mails, webhooks and payment start | `form`, `submission` (status `completed` or `awaiting_payment`), `payload` (submitted data as entered) |
| `Submission\Domain\Event\WizardSubmissionCompletedEvent` | Once per submission, when it reaches `completed`: right after it is stored when nothing holds it, or when its payment completes | `wizard`, `submission` |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent` | Per payment attempt (also retries), just before the user is redirected to the provider | `form`, `submission`, `paymentUrl`, `payment` |
| `Commerce\Domain\Event\WizardPaymentFailedEvent` | When *starting* a payment attempt fails; the error is rethrown after the listeners ran | `wizard`, `submission`, `error`, `payment` (null when no attempt was created, e.g. no places left) |

A payment the provider later reports as failed or expired does not dispatch an event; the submission stays
`awaiting_payment` and the payment-failed status mail covers it.

```php
// src/EventListener/PushToCrm.php
namespace App\EventListener;

use App\Message\SyncSubmissionToCrm;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCompletedEvent;

#[AsEventListener]
final readonly class PushToCrm
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function __invoke(WizardSubmissionCompletedEvent $event): void
    {
        $this->bus->dispatch(new SyncSubmissionToCrm($event->submission->getUuid()));
    }
}
```

Listeners run inside the request (or the payment webhook): an exception breaks it. Dispatch a Messenger message for
anything slow or failure-prone, as above. Do not change and save the submission from a listener.

---

## Commerce module and completion gate

Prices, payments, discount codes and VAT form an optional module ([ADR 012](adr/012-forms-core-commerce-optional.md)). It is on by default in 0.7; switch it off to use the bundle for forms and mails only:

```yaml
yiggle_form_wizard:
    commerce:
        enabled: false        # default true in 0.7, false from 1.0
        payment:              # only read when commerce is enabled
            mollie:
                api_key: '%env(MOLLIE_API_KEY)%'
            fake:
                enabled: ~    # null: only in debug mode
```

With commerce disabled the container has no payment, discount or pricing services, the payment routes are not registered, the Sulu admin hides the payment and discount tabs, price settings, discount code list, payment filters, export columns and dashboard widgets, mails and webhooks carry no amounts, and `form_wizard_commerce_enabled()` returns false. Price fields configured earlier still render and complete without a payment (everything is priced at zero). Use `form_wizard_commerce_enabled()` in overridden templates that show prices or a receipt.

### `CompletionGateInterface`

`Submission\Application\Completion\CompletionGateInterface` decides whether a finished wizard completes right away or is *held* until something else happens:

- `holds($wizard, $submission)` runs before the submission is stored. Return `true` to store it as `awaiting_payment` instead of `completed`.
- `start($wizard, $submission)` runs after a held submission is stored. Start what it waits for and return the URL to send the visitor to, or `null` to show the regular finish page.

Core aliases it to a gate that never holds. The commerce module aliases it to the payment gate, which holds a submission with a positive total on a form that takes payments and starts the payment. To hold submissions for something else (an approval, an external check), alias the interface to your own service and complete the submission later from your own code:

```yaml
# config/services.yaml
Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface: '@App\FormWizard\ApprovalGate'
```

Replacing the alias replaces the payment gate too. To keep both, decorate the interface's service (`decorates:
Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface`) and ask the inner gate first.

### Lifecycle mails

Status mails come from `Mail\Application\Type\LifecycleMailTypeProviderInterface` (autoconfigured). Each provider yields `Form\Domain\Mail\LifecycleMailTypeInterface` objects with `key()` and `isDelayed()`, and decides with `appliesToSubmission($type, $submission)` whether one of its mails still fits when it is about to be sent. The commerce module registers `payment_failed` and `payment_reminder`; implement a provider to add mails for your own lifecycle states.

### Personal data

`yiggle:form-wizard:personal-data` shows and exports what other contexts store for a submission through `Submission\Application\Privacy\PersonalDataSectionInterface` (autoconfigured): `key()` for the JSON export, `label()` and `summarize()` for the overview table, `export()` for the data. The commerce module adds the payment attempts.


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
| `submission/wizard/_widget.html.twig` / `_widget_inner.html.twig` | Turbo frame and state switch (form, success, payment result) |
| `submission/wizard/variants/card.html.twig`, `inline.html.twig` | Layout of the form; build your own with `form_start(form, { attr: yw_form_attributes(wizardId) })` |
| `submission/wizard/_header.html.twig` | Progress segments and stepper |
| `submission/wizard/_step_intro.html.twig` | Step title (`yw_heading()`) and instruction |
| `submission/wizard/_fields.html.twig` | Field grid of the current step |
| `submission/wizard/_actions.html.twig` | Back / next / finish / reset buttons |
| `submission/wizard/_sidebar.html.twig`; `commerce/wizard/_receipt.html.twig`, `_receipt_mobile.html.twig` | Receipt (one partial for sidebar, mobile `<details>` and streams) |
| `submission/wizard/_success.html.twig`, `_summary_details.html.twig`; `commerce/wizard/_payment_result.html.twig` | End states |
| `submission/form/wizard_theme.html.twig` | Form theme; blocks `form_row`, `form_label`, `form_label_content`, `form_help`, `form_errors`, `choice_row`, `choice_widget_expanded`, `checkbox_row`, `wizard_repeatable_group_row`, `yw_repeatable_row`, `wizard_content_block_row`, `wizard_file_upload_row`, `yw_width`, `yw_describedby` |
| `commerce/payment/retry.html.twig` | Pay-again page, extends `theme.page_template` |
| `mail/emails/wizard_mail.html.twig`, `.txt.twig` | Mail (see *Mail design tokens*) |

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
