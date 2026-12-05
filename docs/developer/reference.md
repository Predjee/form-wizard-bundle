# Reference

> **Who is this for:** developers integrating with the bundle at runtime.
> **What you will know:** every event, message, injectable service, tag, Twig function, console command and translation domain.

Class names are relative to `Yiggle\FormWizardBundle\`. Everything here is `@api`, except the Twig blocks and
templates, whose contract is described in [Templates and styling](extending/templates.md).

## Events

All events are dispatched synchronously with Symfony's event dispatcher, after the state they describe is saved
([ADR 002](../adr/002-domain-events.md)). No listener can stop or undo the step: a listener that throws fails the
current request (or payment webhook), while the stored state stays. Use them to react, see [Events](extending/events.md).

| Event | When | Payload |
|-------|------|---------|
| `Submission\Domain\Event\WizardSubmissionCreatedEvent` | Once per submission, right after it is stored, before mails, webhooks and payment | `form`, `submission`, `payload` (answers as entered) |
| `Submission\Domain\Event\WizardSubmissionCompletedEvent` | Once per submission, when it reaches `completed`: when stored if nothing holds it, else when its payment completes | `wizard`, `submission` |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent` | Per payment attempt, retries included, before the redirect to the provider | `form`, `submission`, `paymentUrl`, `payment` |
| `Commerce\Domain\Event\WizardPaymentFailedEvent` | When starting an attempt fails; the error is rethrown after the listeners | `wizard`, `submission`, `error`, `payment` (or `null`) |

## Messages

Only the class names are `@api`, for `framework.messenger.routing`; constructing or dispatching these messages is
internal ([ADR 010](../adr/010-asynchronous-submission-processing.md)).

| Message | Transport | Handled |
|---------|-----------|---------|
| `Submission\Application\Message\ProcessSubmission` | Async: route to `processing.queue_transport` | Confirmation and notification mails of a completed submission. |
| `Mail\Application\Message\SendStatusMail` | Async | One lifecycle mail, also delayed reminders. |
| `Webhook\Application\Message\SendWebhook` | Async | One webhook delivery. |
| `Submission\Application\Message\CompleteWizard` | Sync: never route it | Stores the finished wizard; the request needs its result. |

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        routing:
            Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission: async
            Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail: async
            Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook: async
```

The admin writes through its own messages on `sulu_message_bus`; they are internal, see
[Architecture](architecture.md#admin-writes).

## Services

Inject these by interface. They are the supported way to read and act on forms and submissions from your code.

| Service | Use it to |
|---------|-----------|
| `Submission\Application\Provider\WizardFormProviderInterface` | Read forms, a submission by reference, and paged submissions per form with their count. Public, so also usable from a controller. |
| `Form\Domain\Repository\WizardFormRepositoryInterface` | Load and save forms when you change your own fields on them. |
| `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` | Load and save submissions, for example to complete one your gate held. |
| `Form\Domain\Model\WizardFormFactoryInterface`, `Submission\Domain\Model\WizardSubmissionFactoryInterface` | Create a form or submission of the configured class. |
| `Form\Domain\Condition\ConditionEvaluatorInterface` | Ask which fields and options are visible for a set of answers. |
| `Mail\Application\Port\SubmissionMailerInterface` | Send a submission's mails again, or test mails to an address. |
| `Submission\Application\Security\ReturnUrlServiceInterface` | Validate and sign return URLs, for example in a payment provider. |
| `Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface`, `Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface` | Read payment attempts and price settings. Commerce only. |

Replaceable by alias: `Submission\Application\Completion\CompletionGateInterface`
([Completion gates](extending/completion-gates.md)), `Submission\Application\Security\CaptchaVerifierInterface`
([Captcha](extending/captcha.md)) and `ReturnUrlServiceInterface`.

## Tags

Attributes and interfaces add these tags through autoconfiguration; you rarely write them yourself.

| Tag | Added by |
|-----|----------|
| `yiggle_form_wizard.field_type_handler` | `#[AsWizardFieldType]` |
| `yiggle_form_wizard.payment_provider` | `#[AsPaymentProvider]` |
| `yiggle_form_wizard.admin.settings_section` | `FormSettingsSectionInterface` |
| `yiggle_form_wizard.admin.list` | `AdminListInterface` |
| `yiggle_form_wizard.admin.form` | `AdminFormInterface` |
| `yiggle_form_wizard.form_list_column` | `WizardFormListColumnInterface` |
| `yiggle_form_wizard.submission_list_column` | `SubmissionListColumnInterface` |
| `yiggle_form_wizard.lifecycle_mail_type_provider` | `LifecycleMailTypeProviderInterface` |
| `yiggle_form_wizard.personal_data_section` | `PersonalDataSectionInterface` |
| `yiggle_form_wizard.submission_record_hold` | `SubmissionRecordHoldInterface`: retention anonymises a held submission instead of deleting it |

## Twig functions

| Function | Returns |
|----------|---------|
| `form_wizard(id)` | The rendered wizard with that form UUID, inside its Turbo frame. |
| `form_wizard_commerce_enabled()` | Whether Commerce is enabled. |
| `form_wizard_shows_receipt(wizard)` | Whether the form shows a receipt. |
| `yw_class(element, extra = '')` | Hook class, configured classes and `extra`. |
| `yw_width_class(width)` | `yw-col-N` plus `theme.classes.width_N`. |
| `yw_heading(offset = 0)` | Heading tag name: `theme.heading_level` plus `offset`. |
| `yw_form_attributes(wizardId, attr = {})` | The `<form>` attributes that wire the Stimulus controllers. |
| `yw_page_template()` | `theme.page_template`, or `null`. |
| `yw_captcha(wizard)` | `{template, site_key}` of the captcha widget, or `null` when the form asks none. |

Templates, form-theme blocks and the `yw-*` element keys are listed in [Templates and styling](extending/templates.md).

## Console commands

| Command | Does |
|---------|------|
| `yiggle:form-wizard:check` | Checks the host setup: migrations, Messenger, admin build (including the form builder with `admin.form_editor: builder`), uploads, mailer and Commerce. |
| `yiggle:form-wizard:validate` | Checks every form for empty steps, fields without a label, broken or contradicting rules, groups without fields, missing receivers and invalid prices. |
| `debug:form-wizard` | Shows the registered field types, module sections such as payment providers, and the configuration. |
| `yiggle:form-wizard:purge` | Deletes or anonymises submissions older than their retention period. |
| `yiggle:form-wizard:purge-uploads` | Deletes uploads of wizards that were never finished. |
| `yiggle:form-wizard:personal-data` | Finds, exports or deletes the submissions that contain an e-mail address. |
| `make:wizard-field-type`, `make:wizard-payment-provider` | Generate a field type or payment provider (needs `symfony/maker-bundle`). |

How and when to run them is in [Operating](../user/operating.md).

## Translation domains

| Domain | Holds |
|--------|-------|
| `admin` | Sulu admin labels, including field type names (`yiggle_form_wizard.form.field.type.<key>`). |
| `yiggle_form_wizard` | Website and mail texts, validation messages. |

The bundle ships English and Dutch. Override a key in your own `translations/<domain>.<locale>.yaml`.

## Routes

| Route | Path | For |
|-------|------|-----|
| `fw_wizard` | `/_wizard/{id}` | The wizard's Turbo frame; every step posts here. |
| `fw_wizard_payment_webhook` | `POST /wizard/webhook/{provider}` | Payment provider notifications. |
| `fw_wizard_pay` | `/_wizard/pay/{submission}` | The pay-again page. |
| `fw_wizard_preview` | `POST /_wizard/preview/{id}` | Receipt preview while the visitor answers. |

The last three exist only when Commerce is enabled. Pages embed the wizard with `form_wizard()` or the Sulu
content controller, see [Installation](../user/installation.md).
