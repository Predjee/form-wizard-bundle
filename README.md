# Yiggle Form Wizard Bundle

[![CI](https://github.com/Predjee/form-wizard-bundle/actions/workflows/ci.yml/badge.svg)](https://github.com/Predjee/form-wizard-bundle/actions)
[![Latest Version](https://img.shields.io/packagist/v/yiggle/form-wizard-bundle.svg)](https://packagist.org/packages/yiggle/form-wizard-bundle)
[![Downloads](https://img.shields.io/packagist/dt/yiggle/form-wizard-bundle.svg)](https://packagist.org/packages/yiggle/form-wizard-bundle)
[![License](https://img.shields.io/github/license/Predjee/form-wizard-bundle.svg)](LICENSE)

## Concept

The bundle implements a **content-driven form workflow engine**.

A wizard consists of:

```
Wizard → Steps → Fields → Submission
```

Optionally a wizard may include:

- Payment handling
- Notifications
- Export integrations

The runtime flow is powered by **Symfony Form Flow** while the configuration is managed via **Sulu Admin blocks**.

A **Sulu 3** bundle that provides a configurable **multi-step form wizard** with:

- **Sulu Admin** configuration (forms, steps, fields, receivers)
- Website rendering via a wizard controller + Symfony Forms
- Optional **payment provider integration** (e.g. Mollie)
- Email notifications (admin and customer)
- Export of submissions

> **Status: pre-1.0.** The public API is intended to be stable, but namespaces and extension points may still evolve.

---

## Compatibility

| Component    | Supported      |
|--------------|----------------|
| PHP          | 8.4+           |
| Symfony      | 7.4 / 8.x      |
| Sulu         | 3.x            |
| Doctrine ORM | 2.20+ / 3.x    |

---

## Installation

### 1. Enable the Yiggle recipe repository

The bundle ships its Symfony Flex recipes in a custom repository.

```bash
composer config --no-plugins --json extra.symfony.endpoint \
'["https://api.github.com/repos/Predjee/symfony-recipes/contents/index.json?ref=main","flex://defaults"]'
```

### 2. Install the bundle

```bash
composer require yiggle/form-wizard-bundle
```

The Flex recipe will automatically install:

- Routes
- Default configuration
- Post-install instructions

---

## Database

The bundle ships Doctrine entities and expects your project to manage migrations.

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

---

## Sulu Admin Integration

The bundle provides a Sulu admin module to manage:

- Wizards (forms)
- Steps
- Fields
- Email receivers
- Submissions export

Sulu roles use separate permissions for form management and submission exports. Grant `VIEW`, `ADD`, `EDIT`, and `DELETE` on `yiggle.dynamic_form_wizard` as needed. Grant `VIEW` on `yiggle.dynamic_form_wizard_submissions` only to roles that may access submitted personal data and CSV exports.

The menu has one **Yiggle Form Wizard** item with two sub items, **Forms** and **Processing**, each shown only with its own permission.

### Processing dashboard

Grant `VIEW` on `yiggle.dynamic_form_wizard_processing` to technical roles that look after the background processing (Messenger). This screen is meant for developers and hosting support, so unlike the rest of the admin it uses technical terms. It shows no answers or email addresses.

**Overview** (refreshes every 30 seconds) shows one status per signal and an overall status:

| Signal | Source | Needs attention when |
|---|---|---|
| Queue | message count of the queue transport (`MessageCountAwareInterface`); delayed messages count once due | messages wait while the consumer is silent (error) |
| Consumer last active | heartbeat written to `cache.app` by `messenger:consume` on the queue transport | silent for more than 5 minutes (error with waiting messages, otherwise warning); empty after a deploy or `cache:clear` until the next run |
| Failed messages | message count of the failure transport | above 0 (error) |
| Missing confirmation | paid or free submissions older than 15 minutes without a logged confirmation | above 0 (warning) |
| Open payments | payments of the last 7 days still open or pending after 60 minutes, usually a missed webhook | above 0 (warning) |

Below the signals, **Throughput** compares the last 24 hours with the last 7 days: registrations started, paid or free, open, failed/cancelled/expired and mails sent per type.

**Failed messages** lists the failure transport (`ListableReceiverInterface`, up to 100): when it failed, which mail, form and reference, the number of retries and the error. With `EDIT`, **Retry** dispatches the message again and removes it from the failure transport; with `DELETE` it can be removed. A mail that was already sent is never sent twice.

**Missing confirmation** lists those submissions (up to 100, oldest first). With `EDIT` on `yiggle.dynamic_form_wizard_submissions`, **Send confirmation again** is available there too.

The transports default to `async` and `failed`; change them when your Messenger config uses other names:

```yaml
yiggle_form_wizard:
  processing:
    queue_transport: async
    failure_transport: failed
```

The dashboard reads Messenger through its interfaces, so it works with the Doctrine transport and others that support counting and listing. A figure that cannot be read shows as unknown. No migration needed.

With `VIEW` on `yiggle.dynamic_form_wizard_submissions`, a form gets a **Submissions** tab: newest first, with reference, date, the customer's email address, total, payment status and whether the confirmation was sent. Search matches the reference or any answer. With `EDIT` on the same permission, **Send confirmation again** sends the confirmation of the selected paid or free submissions right away:

- never sent (still queued or failed): the mail to the customer and the mail to us go out and are logged, so the queue will not send them a second time;
- sent before: only the customer gets it again.

Rebuild the Sulu admin after updating the bundle.

CSV exports neutralize formula-like headers and submitted values before they are opened in spreadsheet applications. Bundle-generated dates and amounts retain their original formatting.

**Export** on a form opens a dialog to choose the file type, payment statuses, period, total range and answer filters. Answer filters offer the fields of that form with the same operators as the rule builder; a filter on a field inside a repeatable group keeps only the rows that match. Forms with payments default to paid submissions.

- **Excel (.xlsx)** has a bold, frozen header with filter buttons, fitted columns and real dates and amounts. It is written by the bundle itself and only needs PHP's `zip` extension; without it the dialog offers CSV only.
- **CSV** stays available; both formats contain a *Payment status* column for forms with payments.
- Developers can call `GET /admin/api/fw/forms/{id}/submissions.{xlsx|csv}` with `statuses[]`, `from`, `to` (`Y-m-d`), `minTotal`, `maxTotal` and `filters` (JSON list of `{key, operator, value}`; keys come from `GET /admin/api/fw/forms/{id}/export-options`). Invalid filters return HTTP 422. Without parameters the old behaviour applies.

Import the bundle's admin JavaScript in `assets/admin/app.js`:

```javascript
import '@yiggle-form-wizard/admin/index.js';
```

Add the alias to your admin webpack config (`assets/admin/webpack.config.js`):

```javascript
config.resolve.alias = {
    ...config.resolve.alias,
    '@yiggle-form-wizard': path.resolve(__dirname, '..', '..', 'vendor', 'yiggle', 'form-wizard-bundle', 'assets'),
};
```

Rebuild the Sulu admin interface:

```bash
php bin/console sulu:admin:update-build
```

Rebuild the admin after every bundle update that touches `assets/admin`. If your admin `package.json` installs the bundle as a `file:` dependency, run `npm install` in `assets/admin` first so the copy in `node_modules` is refreshed. The admin code is plain JavaScript (no JSX), because Sulu's webpack config only transpiles `sulu-*-bundle` packages from `node_modules`.

#### Mail variables

Mail subjects and texts accept variables, inserted with the **Insert data** button below the field: `{{field_name}}` for any answer (hidden answers are empty), and `{{reference}}`, `{{date}}`, `{{total}}`, `{{payment_status}}`, `{{form}}`. Add a fallback with `{{nickname|friend}}`. Values are escaped before they are inserted.

#### Text and image blocks

The **Text / image** field shows editor text and an optional image from the media library between the fields, for example an explanation or the terms. It takes no input and leaves nothing in submissions, mails or the export; it is also not offered in rules or as a mail variable. It supports *When to show?* like any field, and its HTML is sanitized. Tick *Show the label as a heading* to use the label as a heading.

#### File uploads

The **File upload** field lets visitors attach files. Editors choose the allowed kinds (*Images*, *PDF*, *Word/Excel*), the maximum size per file in MB, the maximum number of files, and whether the mail to us gets the files as attachments or as download links. The customer mail only lists the file names. File uploads cannot be used inside a repeatable group.

- The type is checked on the file content, not on the extension or the type the browser sends. SVG is never accepted.
- Files are stored right away under random names in a temporary folder, so they survive going back and forth between steps. Only files uploaded in the visitor's own session can be kept. When the form is finished they move to the submission; files of hidden fields and unfinished forms stay behind.
- Admins with access to submissions download files from the link in the mail or the CSV export (`/admin/api/fw/submissions/{submission}/files/{file}`). Files are always served as a download.

```yaml
yiggle_form_wizard:
  uploads:
    directory: '%kernel.project_dir%/var/form_wizard_uploads' # default, outside the webroot
    # filesystem: 'my.flysystem.storage'                     # or any League\Flysystem\FilesystemOperator service
    max_file_size_mb: 10                                      # upper limit for every field
```

Delete uploads of unfinished forms regularly, for example hourly from cron:

```bash
php bin/console yiggle:form-wizard:purge-uploads --older-than=24
```

Make sure PHP's `upload_max_filesize` and `post_max_size` are at least as large as the limits you allow.

#### Mail look and templates

Set the default look of all mails in the bundle configuration:

```yaml
yiggle_form_wizard:
  mail:
    brand_color: '#a3c644'          # top bar and buttons
    logo_url: '/build/images/logo.png' # absolute, or relative to the site the form was filled in on
    footer_text: "Avond4daagse Utrecht\ninfo@example.com"
    templates:                       # optional, editors pick one by name per form
      event:
        label: 'Event mail'
        html: 'emails/event.html.twig'
        text: 'emails/event.txt.twig' # optional, defaults to the bundle's plain-text template
```

Editors can override color, logo (from the media library) and footer per form under **Look of the mails** on the email tab, and choose a registered template there; the choice only appears when templates are registered. Every mail is sent with an HTML and a plain-text part.

To change the bundle template for the whole site, use the standard Symfony bundle override: copy `templates/emails/wizard_mail.html.twig` (and `wizard_mail.txt.twig`) to `templates/bundles/YiggleFormWizardBundle/emails/` in your project. Templates receive `wizard`, `branding` (`brandColor`, `logoUrl`, `footerText`), `senderName`, `introText`, `introPlain`, `fields`, `showData`, `receipt`, `currency`, `reference`, `paymentStatus` and `paymentUrl`.

**Send test mail to me** in the toolbar of the email tab sends the mail to us and the mail to the customer, filled with example answers, to the email address of the logged-in admin. It uses the saved settings.

#### Payment mails

The mail to the customer is the confirmation after a successful payment. Under **Payment mails to the customer** you can also switch on a mail when a payment fails or is cancelled, and a reminder when a payment is still open after a number of hours (24 by default). Both are off by default, can have their own subject and text (empty means a standard text) and contain a **Pay now** button. That button opens a signed page (`/_wizard/pay/{submission}`, valid for 14 days) where the customer starts a new payment for the same registration; opening the link alone never starts a payment, so mail link scanners are harmless. Override `@YiggleFormWizard/payment/retry.html.twig` to use your own layout.

Each mail, including the confirmation, is sent at most once per registration, also when webhooks or workers run twice. Route the messages to an asynchronous transport; the reminder relies on a delayed message:

```yaml
framework:
  messenger:
    routing:
      'Yiggle\FormWizardBundle\Message\ProcessSubmission': async
      'Yiggle\FormWizardBundle\Message\SendStatusMail': async
```

#### Repeatable groups in mail texts

For a repeatable group such as `participants`, *Insert data* offers:

- **Repeat per row (block)** – inserts `{{#participants}}`, a line with `{{nr}}.` and every row field, and `{{/participants}}`. Everything between the markers is repeated once per row; inside it `{{firstName}}` means the first name of that row.
- `{{participants}}` – one line per row (`1. Jan, Jansen, 5 km`), `{{participants.count}}` – the number of rows, `{{participants.firstName}}` – that field of all rows (`Jan, Piet`).

There is deliberately no "row 1" variable: the number of rows differs per submission, the repeat block always fits.

#### Conditional receivers and texts

Every receiver of the mail to us has a **When to send to this receiver?** section (*Always send* / *Only send if…*), for example to copy the route team only for the 25 km. The mail to the customer can have **Extra texts** below the main text, each with its own **When to show this text?** rule and the same **Insert data** button. Because mails go out after the form is finished, these rules may use every field of the form. A stored rule that can no longer be read never matches.

#### Visibility rules

Every field and every step has a **When to show?** section. Editors choose *Always show* or *Only show if…* and build the rule as a sentence: *[field] [is] [value]*. Only fields that come earlier in the form are offered, by label and grouped per step; operators and values follow the chosen field (its options for choice fields, nothing for checkboxes). With two or more rules they choose whether *all* or *any* must match. Fields inside a repeatable group and individual options of a choice field have the same section, so a participant's *Class* can depend on the *School* chosen in the same row (*In this row*). The builder warns when a rule points to a deleted field or option, or can never match, and collapsed blocks show an *Only visible under conditions* badge. Incomplete rules are rejected on save with HTTP 422.

> **Note:** The admin build output (`public/build/admin`) should be committed to your repository. Answer `n` when prompted to overwrite `webpack.config.js` and `package.json` during the build.

---

## Frontend Assets

The bundle ships optional frontend helpers.

### CSS

An optional stylesheet is available:

```javascript
import '@yiggle-form-wizard/styles/form_wizard.css';
```

Import it in your frontend build (Webpack, Vite, AssetMapper, etc.).

### Stimulus controllers (AssetMapper, no build step)

The bundle maps its controllers for AssetMapper and ships UX package metadata. With `symfony/stimulus-bundle` installed, enable them in `assets/controllers.json`:

```json
{
    "controllers": {
        "@yiggle/form-wizard-bundle": {
            "condition": { "enabled": true, "fetch": "eager" },
            "field-validation": { "enabled": true, "fetch": "eager" },
            "receipt-trigger": { "enabled": true, "fetch": "eager" },
            "repeatable": { "enabled": true, "fetch": "eager" }
        }
    },
    "entrypoints": []
}
```

No `asset_mapper.yaml` path, importmap entry or `app.register()` call is needed. The controller names in the markup are `yiggle--form-wizard-bundle--condition`, `--field-validation`, `--receipt-trigger` and `yw-repeatable`.

### Spam protection and proxies

The honeypot, minimum fill time and per-IP limit work out of the box (`yiggle_form_wizard.spam_protection`). Behind a load balancer or TLS proxy, configure `framework.trusted_proxies` and `trusted_headers`, otherwise every visitor has the proxy's IP address and they share one limit.

### Personal data requests

```bash
bin/console yiggle:form-wizard:personal-data jan@example.com --export=jan.json
bin/console yiggle:form-wizard:personal-data jan@example.com --delete
```

### Conditional fields

Fields with a "Show only if…" rule are rendered hidden and revealed in the browser by the
`condition` controller. Register it next to the other controllers. With AssetMapper or the
Stimulus bridge, enable it in `assets/controllers.json`:

```json
{
    "controllers": {
        "@yiggle/form-wizard-bundle": {
            "condition": {
                "enabled": true
            }
        }
    }
}
```

When registering controllers manually:

```javascript
import ConditionController from '@yiggle-form-wizard/controllers/condition_controller';

app.register('yiggle--form-wizard-bundle--condition', ConditionController);
```

Steps with a rule are skipped while it is not met; the progress bar only counts visible steps. Hidden fields are disabled, so their values are never posted, and the receipt refreshes when
a priced field appears or disappears. The server re-evaluates every rule on submit, so the
controller is a convenience, not a security boundary.

### Return location

Use the `return_to` query parameter to send a visitor back to a page after completing a wizard. It accepts a root-relative path such as `/contact/bedankt`, or an absolute `http(s)` URL on the current host. External hosts and unsafe schemes are ignored; the visitor then returns to the wizard page.

---

## Configuration

```yaml
# config/packages/yiggle_form_wizard.yaml

yiggle_form_wizard:
    limits:
        # Hard server-side ceiling for repeatable groups; defaults to 50.
        max_repeatable_rows: 50

    notifiers:
        email:
            default_from_email: '%env(default::YIGGLE_FORM_WIZARD_DEFAULT_FROM_EMAIL)%'
            default_from_name: '%env(default::YIGGLE_FORM_WIZARD_DEFAULT_FROM_NAME)%'

    payment:
        mollie:
            enabled: '%env(bool:default::YIGGLE_FORM_WIZARD_MOLLIE_ENABLED)%'
            api_key: '%env(default::YIGGLE_FORM_WIZARD_MOLLIE_API_KEY)%'
            webhook_url_base: '%env(default::YIGGLE_FORM_WIZARD_MOLLIE_WEBHOOK_URL_BASE)%'
```

Repeatable groups enforce their configured `minRows` and `maxRows` values on the server. If `maxRows` is omitted, `limits.max_repeatable_rows` applies; configured maxima cannot exceed this global safety limit.

Optional environment variables:

```
YIGGLE_FORM_WIZARD_DEFAULT_FROM_EMAIL
YIGGLE_FORM_WIZARD_DEFAULT_FROM_NAME

YIGGLE_FORM_WIZARD_MOLLIE_ENABLED
YIGGLE_FORM_WIZARD_MOLLIE_API_KEY
YIGGLE_FORM_WIZARD_MOLLIE_WEBHOOK_URL_BASE
```

---

## Extension Points

The bundle is designed to be extensible without modifying core code. See [docs/extension-points.md](docs/extension-points.md) for full documentation.

### Retention (GDPR)

Delete old submissions, including uploads, from cron or the scheduler:

```bash
bin/console yiggle:form-wizard:purge-submissions --older-than=12 --anonymize-paid
```

`--anonymize-paid` keeps paid and refunded submissions for the bookkeeping (amount, status, date, reference) without answers or files. Use `--dry-run` to see the numbers first, `--form=<uuid>` for one form, or set a default with `yiggle_form_wizard.retention.months`.

### Field Types

Built in: text, multi-line text, e-mail, phone, date, whole and decimal number, checkbox, checkbox with price, choice with price (select, radio or checkboxes), yes/no with price, **quantity with price** (unit price × quantity, with minimum, maximum, step and default; the receipt shows "3 × € 15,00"), repeatable group, file upload and text / image block. Free-text fields are limited server-side to 255 (text), 254 (e-mail), 40 (phone) and 5000 (multi-line) characters.

Register your own type:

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

### Payment Providers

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
        // return checkout URL
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        // query provider
    }
}
```

### Notifications

```php
#[AutoconfigureTag('yiggle_form_wizard.wizard_notifier')]
final class MyNotifier implements WizardNotifierInterface
{
}
```

---

## Events

The bundle dispatches Symfony events throughout the wizard lifecycle. See [docs/payment-lifecycle.md](docs/payment-lifecycle.md) for the full flow.

| Event | Description |
|-------|-------------|
| `WizardSubmissionCreatedEvent` | Dispatched when a user starts a new wizard |
| `WizardPaymentInitiatedEvent` | Dispatched when the user is redirected to a PSP |
| `WizardPaymentFailedEvent` | Dispatched if a payment transaction fails |
| `WizardSubmissionCompletedEvent` | Dispatched when the wizard is fully finished |

---

## Development

```bash
composer install
composer qa
```

QA tools include:

- ECS
- PHPStan
- Rector
- PHPUnit

---

## Documentation

- [Mental Model](docs/mental-model.md)
- [Extension Points](docs/extension-points.md)
- [Payment Lifecycle](docs/payment-lifecycle.md)
- [Architectural Decision Records](docs/adr/)

---

## License

MIT

### Payment return screens

Payment return URLs contain a signed submission reference (`fw_submission`) and wizard ID.
The bundle checks the provider's current status before displaying the result:

- Completed payments show the success screen.
- Open or pending payments show a processing message. Refreshing the page checks again.
- Cancelled, failed or expired payments show an error and a **Retry payment** button.
- Fully refunded payments show a refund confirmation without a retry button.

Retries use the existing submission and start a new payment only after checking that the
previous payment has not completed. Retry requests require a token tied to the visitor's
session. Payment initiation failures show the error screen as well; they never show success.
If the provider cannot be reached to check the status, the processing screen is shown and
retrying payment remains unavailable until the status can be confirmed.

Editors can set the processing and failure titles and messages in each wizard's details.
Empty settings use the English or Dutch translation defaults. These messages are plain text
and are HTML-escaped when displayed. Existing success title, message and link settings
continue to control the success screen, with translated defaults for an empty title/message.

Payment webhooks must use the provider stored on the submission. A provider mismatch returns
HTTP 404. Unknown transaction references receive the same empty HTTP 200 response as known
transactions and are logged. Provider API errors return HTTP 500 so the provider can retry;
they do not change the stored payment status.

A completed payment can only remain completed or become `Refunded`. A refunded payment
remains refunded. Other statuses follow the provider's current status, allowing delayed
confirmation and new payment attempts on the same submission. Full Mollie refunds (including
amounts above the original payment) become `Refunded`; partial refunds remain `Completed`.

## Security

Configure Symfony's `framework.trusted_hosts` in the host application. Use anchored patterns
for the domains that actually serve the forms; do not accept arbitrary hostnames. Return
URLs are validated against the current request host, so the trusted-host configuration is
part of that protection. For example:

```yaml
framework:
  trusted_hosts: ['^www\.example\.com$', '^example\.com$']
```

Configure rate limiting in the host application or reverse proxy for public wizard GET/POST
requests and receipt previews (`/_wizard/{id}` and `/_wizard/preview/{id}`). Include embedded
form submission routes as well. Choose limits that fit normal form use and configure trusted
proxies before relying on client IPs. Keep provider webhooks reachable and allow their retry
traffic; provider failures deliberately return HTTP 500.

Only trusted editors with the form administration edit permission should be allowed to write
success messages, step instructions and email introductions. The bundle sanitizes these
values at rendering with `symfony/html-sanitizer`, using the named sanitizer
`yiggle_form_wizard.admin_html`. Safe formatting and links are retained; scripts, embedded
content, event handlers and unsafe link schemes are removed. Submitted field values remain
HTML-escaped. Custom templates must use `sanitize_html('yiggle_form_wizard.admin_html')`
for editor HTML and must never apply `raw` to stored or submitted values directly.

Signed payment return URLs expire after 24 hours. Expired links and legacy signatures without
an expiration are ignored; payment webhooks can still reconcile the submission. Full signed
URLs are not written to the bundle's debug logs.

The **Published** setting controls public form access. Unpublished forms return HTTP 404
for rendering, submission and receipt-preview requests. Publication is checked server-side
before form processing. The new `published` property defaults to `true`, including existing
forms when the host migration adds the column with a true default. Editors can unpublish a
form without deleting its submissions.

## Condition evaluation API

Condition value objects and the shared evaluation API are enforced server-side in form
submission, storage, pricing, emails and exports. The editor rule builder, live browser
updates and navigation step skipping remain separate roadmap tickets.

Inject `Domain\Contract\ConditionEvaluatorInterface` to evaluate rules. Answers use the
same shape as submission data: `[stepUuid => [fieldName => value]]`. Source references use
stable field names and step UUIDs, not editable labels:

```php
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;

$conditions = new ConditionSet('all', [
    new ConditionRule(
        new ConditionFieldReference('step-membership', 'membership'),
        ConditionOperator::Is,
        'member',
    ),
]);
$stepField->setConditions($conditions);
$visible = $evaluator->visibleFields($wizard, $submittedData);
$isVisible = $visible->isVisible('step-details', 'member_number');
```

Steps also expose `getConditions()` and `setConditions()`. Both step and step-field condition
columns are nullable JSON; null keeps existing unconditional behavior. `ConditionSet`
provides `toArray()` and `fromArray()` for persistence and integrations:

```json
{
  "match": "all",
  "rules": [
    {
      "field": {"step": "step-membership", "name": "membership"},
      "operator": "is",
      "value": "member"
    }
  ]
}
```

Rules support `Is`, `IsNot`, `IsOneOf`, `IsNoneOf`, `IsFilled`, `IsEmpty`, `IsChecked`,
`IsNotChecked`, `GreaterThan` and `LessThan`. Multi-select `Is` checks whether the answer
contains the value; `IsOneOf` checks for overlap and `IsNoneOf` for no overlap. Numeric
comparisons are strict greater/less comparisons on finite numeric values. Scalar choice
IDs compare as strings, preserving leading zeros. Date objects compare as `Y-m-d`.

Null, false, an empty list and blank/whitespace-only strings count as empty; zero is filled.
Checked values are true, 1, `"1"`, `"true"` and `"on"`; unchecked values are null, false, 0,
`"0"`, `""`, `"false"` and `"off"`. Other checkbox values match neither checkbox operator.

A set uses `all` or `any`, without nesting. An empty `all` set is satisfied, while an empty
`any` set is not. Missing sources fail the whole set closed, even for an `any` group. For
standalone `isSatisfied()`, include null for a known unanswered field. `visibleFields()`
does this automatically, resolves fields in position order and ignores answers from hidden
or unknown sources. Later references and cycles remain invisible without throwing. Step
conditions gate all of their fields, and absent visibility-map entries return false.

Field handlers expose `getSupportedConditionOperators()`. The base handler offers equality
and empty/filled operators; numeric handlers add comparisons, choice handlers add membership,
checkbox handlers offer checked/unchecked and empty/filled, and repeatable groups offer only
empty/filled. Custom handlers can override this list. See
[ADR 008](docs/adr/008-shared-condition-evaluation.md) for the evaluation contract.

### Server-side enforcement

Before a step is validated, the server combines saved answers with the current submitted
step and evaluates visibility. Hidden fields do not run required or other field constraints,
and their submitted values are discarded. Source answers use the form's model conversions,
including text trimming and checkbox values. Visible required fields still validate normally.

At completion the server filters all steps again, so changing an earlier answer cannot leave
hidden values in the submission or submission-created event. Explicitly submitting an empty
step clears its saved answers. Receipt previews replace the submitted step as well, including
previously checked values that are now omitted.

Hidden fields contribute neither field prices nor base prices to receipts or payments. The
wizard's fixed amount remains payable. Email omits hidden answers and cannot use a hidden
customer-email field as a recipient. CSV keeps every configured column but leaves hidden
cells empty; hidden repeatable groups add no rows and have empty child/price cells. Historical
submission exports and notifications use the current wizard conditions without changing the
stored submission. Conditions remain off by default because existing condition columns are
null. See [ADR 009](docs/adr/009-server-side-condition-enforcement.md) for the enforcement flow.
