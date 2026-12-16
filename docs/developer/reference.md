# Reference

> **Who is this for:** developers integrating with the bundle at runtime.
> **What you will know:** every event, message, injectable service, tag, Twig function, console command and translation domain.

Class names are relative to `Yiggle\Hive\`. Everything here is `@api`, except the Twig blocks and
templates, whose contract is described in [Templates and styling](extending/templates.md).

## Events

All events are dispatched synchronously with Symfony's event dispatcher, after the state they describe is saved
([ADR 002](../adr/002-domain-events.md)). No listener can stop or undo the step: a listener that throws fails the
current request (or payment webhook), while the stored state stays. Use them to react, see [Events](extending/events.md).

| Event | When | Payload |
|-------|------|---------|
| `Submission\Domain\Event\SubmissionCreatedEvent` | Once per submission, right after it is stored, before mails, webhooks and payment | `form`, `submission`, `payload` (answers as entered) |
| `Submission\Domain\Event\SubmissionCompletedEvent` | Once per submission, when it reaches `completed`: when stored if nothing holds it, else when its payment completes | `form`, `submission` |
| `Submission\Domain\Event\SubmissionCancelledEvent` | Once per submission, when an editor cancels it in the inbox; never refunds | `form`, `submission`, `placesReleased` |
| `Payment\Domain\Event\PaymentInitiatedEvent` | Per payment attempt, retries included, before the redirect to the provider | `form`, `submission`, `paymentUrl`, `payment` |
| `Payment\Domain\Event\PaymentFailedEvent` | When starting an attempt fails; the error is rethrown after the listeners | `form`, `submission`, `error`, `payment` (or `null`) |
| `Payment\Domain\Event\PaymentChargedBackEvent` | Once per payment, when the customer's bank takes a paid payment back | `form`, `submission`, `payment` |
| `Ordering\Domain\Event\OrderPlacedEvent` | Once per order, when a submission with prices is stored | `order` |
| `Ordering\Domain\Event\OrderPaidEvent` | Once per order, when an online payment completes or an editor marks it paid | `order` |
| `Ordering\Domain\Event\OrderRefundedEvent` | Once per refund, when money goes back to the customer, all or part of it | `order`, `refundKey`, `refund` (or `null`) |
| `Ordering\Domain\Event\ExtraPaymentReceivedEvent` | Once per payment that completes on a paid order or a cancelled registration | `order`, `payment` |
| `Ordering\Domain\Event\InvoiceIssuedEvent` | Once per invoice, after it is stored | `invoice` |
| `Ordering\Domain\Event\CreditNoteIssuedEvent` | Once per credit note, after it is stored | `invoice` |
| `Ordering\Domain\Event\BusinessDetailsCompletedEvent` | When a save of the shop settings completes the business details an invoice needs; before they are stored | none |

## Messages

Only the class names are `@api`, for `framework.messenger.routing`; constructing or dispatching these messages is
internal ([ADR 010](../adr/010-asynchronous-submission-processing.md)).

| Message | Transport | Handled |
|---------|-----------|---------|
| `Submission\Application\Message\ProcessSubmission` | Async: route to `processing.queue_transport` | Confirmation and notification mails of a completed submission. |
| `Notification\Application\Mail\Message\SendStatusMail` | Async | One lifecycle mail, also delayed reminders. |
| `Notification\Application\Webhook\Message\SendWebhook` | Async | One webhook delivery. |
| `Ordering\Application\Invoice\Message\IssueMissedInvoices` | Async, with payments | The invoices paid orders missed, once the business details are complete. |
| `Submission\Application\Message\CompleteSubmission` | Sync: never route it | Stores the finished form; the request needs its result. |

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        routing:
            Yiggle\Hive\Submission\Application\Message\ProcessSubmission: async
            Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail: async
            Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook: async
            Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices: async
```

The admin writes through its own messages on `sulu_message_bus`; they are internal, see
[Architecture](architecture.md#admin-writes).

## Services

Inject these by interface. They are the supported way to read and act on forms and submissions from your code.

| Service | Use it to |
|---------|-----------|
| `Submission\Application\Provider\FormProviderInterface` | Read forms, a submission by reference, and paged submissions per form with their count. Public, so also usable from a controller. |
| `Form\Domain\Repository\FormRepositoryInterface` | Load and save forms when you change your own fields on them. |
| `Submission\Domain\Repository\SubmissionRepositoryInterface` | Load and save submissions, for example to complete one your gate held. |
| `Form\Domain\Condition\ConditionEvaluatorInterface` | Ask which fields and options are visible for a set of answers. |
| `Notification\Application\Mail\Port\SubmissionMailerInterface` | Send a submission's mails again, or test mails to an address. |
| `Submission\Application\Security\ReturnUrlServiceInterface` | Validate and sign return URLs, for example in a payment provider. |
| `Payment\Domain\Repository\SubmissionPaymentRepositoryInterface`, `Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface` | Read payment attempts and price settings. Commerce only. |

Replaceable by alias: `Submission\Application\Completion\CompletionGateInterface`
([Completion gates](extending/completion-gates.md)), `Submission\Application\Security\CaptchaVerifierInterface`
([Captcha](extending/captcha.md)) and `ReturnUrlServiceInterface`.

## Tags

Attributes and interfaces add these tags through autoconfiguration; you rarely write them yourself.

| Tag | Added by |
|-----|----------|
| `yiggle_hive.field_type_handler` | `#[AsFieldType]` |
| `yiggle_hive.payment_provider` | `#[AsPaymentProvider]` |
| `yiggle_hive.admin.settings_section` | `FormSettingsSectionInterface` |
| `yiggle_hive.admin.list` | `AdminListInterface` |
| `yiggle_hive.admin.form` | `AdminFormInterface` |
| `yiggle_hive.form_list_column` | `FormListColumnInterface` |
| `yiggle_hive.submission_list_column` | `SubmissionListColumnInterface` |
| `yiggle_hive.lifecycle_mail_type_provider` | `LifecycleMailTypeProviderInterface` |
| `yiggle_hive.personal_data_section` | `PersonalDataSectionInterface` |
| `yiggle_hive.submission_record_hold` | `SubmissionRecordHoldInterface`: retention anonymises a held submission instead of deleting it |

## Twig functions

| Function | Returns |
|----------|---------|
| `hive_form(id)` | The rendered form with that form UUID, inside its Turbo frame. |
| `hive_costs_money(form)` | Whether the form has prices. |
| `hive_shows_receipt(hiveForm)` | Whether the form shows a receipt. |
| `hive_class(element, extra = '')` | Hook class, configured classes and `extra`. |
| `hive_width_class(width)` | `hive-col-N` plus `theme.classes.width_N`. |
| `hive_heading(offset = 0)` | Heading tag name: `theme.heading_level` plus `offset`. |
| `hive_form_attributes(formId, attr = {}, receipt = false)` | The `<form>` attributes that wire the Stimulus controllers; pass `receipt` as `hive_shows_receipt(hiveForm)` to wire the live receipt. |
| `hive_page_template()` | `theme.page_template`, or `null`. |
| `hive_captcha(hiveForm)` | `{template, site_key}` of the captcha widget, or `null` when the form asks none. |

Templates, form-theme blocks and the `hive-*` element keys are listed in [Templates and styling](extending/templates.md).

## Console commands

| Command | Does |
|---------|------|
| `yiggle:hive:check` | Checks the host setup: migrations, Messenger, admin build (including the form builder), uploads, mailer and Commerce. |
| `yiggle:hive:validate` | Checks every form for empty steps, fields without a label, broken or contradicting rules, groups without fields, missing receivers and invalid prices. |
| `debug:hive` | Shows the registered field types, module sections such as payment providers, and the configuration. |
| `yiggle:hive:purge` | Deletes or anonymises submissions older than their retention period. |
| `yiggle:hive:purge-uploads` | Deletes uploads of forms that were never finished. |
| `yiggle:hive:personal-data` | Finds, exports or deletes the submissions that contain an e-mail address. |
| `make:hive-field-type`, `make:hive-payment-provider` | Generate a field type or payment provider (needs `symfony/maker-bundle`). |

How and when to run them is in [Operating](../user/operating.md).

## Translation domains

| Domain | Holds |
|--------|-------|
| `admin` | Sulu admin labels, including field type names (`yiggle_hive.form.field.type.<key>`). |
| `yiggle_hive` | Website and mail texts, validation messages. |

The bundle ships English and Dutch. Override a key in your own `translations/<domain>.<locale>.yaml`.

## Routes

| Route | Path | For |
|-------|------|-----|
| `hive_form` | `/_hive/form/{id}` | The form's Turbo frame; every step posts here. |
| `hive_payment_webhook` | `POST /_hive/webhook/{provider}` | Payment provider notifications. |
| `hive_pay` | `/_hive/pay/{submission}` | The pay-again page. |
| `hive_receipt_preview` | `POST /_hive/receipt-preview/{id}` | Receipt preview while the visitor answers. |

The last three exist only when Commerce is enabled. Pages embed the form with `hive_form()` or the Sulu
content controller, see [Installation](../user/installation.md).
