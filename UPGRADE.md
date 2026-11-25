# Upgrading

## 0.4 to 0.5: reference

These tables compare v0.4.2 with 0.5.0. Look up a name you use in your own code, configuration, templates or translations. Every name is relative to `Yiggle\FormWizardBundle\` (classes) or `@YiggleFormWizard/` (templates).

### Classes

| v0.4.2 | 0.5.0 |
| --- | --- |
| `Application\Contract\EventBusInterface` | removed: inject `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` |
| `Application\Contract\NotificationDispatcherInterface` | `Mail\Application\Port\SubmissionMailerInterface` (`sendSubmissionMails()`) |
| `Application\Contract\WizardCompletionInterface` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\Contract\WizardFormRepositoryInterface` | `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Application\Contract\WizardPaymentInitiatorInterface` | `Commerce\Application\Payment\WizardPaymentInitiatorInterface` |
| `Application\Contract\WizardSubmissionCreatorInterface` | `Submission\Application\Flow\WizardSubmissionCreatorInterface` |
| `Application\Contract\WizardSubmissionRepositoryInterface` | `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` |
| `Application\Data\WizardFlowData` | `Submission\Application\Flow\WizardFlowData` |
| `Application\DTO\Admin\WizardFormAggregateInput` | `Form\Application\Admin\WizardFormAggregateInput` |
| `Application\DTO\Admin\WizardReceiverInput` | `Form\Application\Admin\WizardReceiverInput` |
| `Application\DTO\Admin\WizardStepFieldInput` | `Form\Application\Admin\WizardStepFieldInput` |
| `Application\DTO\Admin\WizardStepInput` | `Form\Application\Admin\WizardStepInput` |
| `Application\Event\WizardCompletedEvent` | `Submission\Application\Event\WizardCompletedEvent` |
| `Application\Event\WizardPaymentFailedEvent` | `Commerce\Domain\Event\WizardPaymentFailedEvent` |
| `Application\Event\WizardPaymentInitiatedEvent` | `Commerce\Domain\Event\WizardPaymentInitiatedEvent` |
| `Application\Event\WizardSubmissionCompletedEvent` | `Submission\Application\Event\WizardSubmissionCompletedEvent` |
| `Application\Event\WizardSubmissionCreatedEvent` | `Submission\Application\Event\WizardSubmissionCreatedEvent` |
| `Application\Export\SubmissionCsvExporter` | `Submission\Application\Export\SubmissionCsvExporter` |
| `Application\MessageHandler\ProcessSubmissionHandler` | `Mail\Application\MessageHandler\SendConfirmationMailsHandler` |
| `Application\Payment\PaymentProviderRegistry` | `Commerce\Application\Payment\PaymentProviderRegistry` |
| `Application\Payment\PaymentProviderRegistryInterface` | `Commerce\Application\Payment\PaymentProviderRegistryInterface` |
| `Application\Security\ReturnUrlService` | `Submission\Infrastructure\Security\ReturnUrlService` |
| `Application\Security\ReturnUrlServiceInterface` | `Submission\Application\Security\ReturnUrlServiceInterface` |
| `Application\Service\FieldValueMapper` | `Submission\Application\FieldValue\FieldValueMapper` |
| `Application\Service\FieldValueMapperInterface` | `Submission\Application\FieldValue\FieldValueMapper` (no interface) |
| `Application\Service\NotificationService` | removed: listen to `WizardSubmissionCompletedEvent` or add a webhook |
| `Application\Service\PaymentStatusProcessor` | `Commerce\Application\Payment\PaymentStatusProcessor` |
| `Application\Service\PriceCalculator` | `Commerce\Application\Pricing\PriceCalculator` |
| `Application\Service\PriceCalculatorInterface` | `Form\Application\Pricing\PriceCalculatorInterface` |
| `Application\Service\ReceiptResolver` | `Submission\Application\Receipt\ReceiptResolver` |
| `Application\Service\WizardCompletionState` | `Submission\Application\Completion\WizardCompletionStateInterface` |
| `Application\Service\WizardManager` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\Service\WizardPaymentInitiator` | `Commerce\Application\Payment\WizardPaymentInitiator` |
| `Application\Service\WizardSubmissionCreator` | `Submission\Application\Flow\WizardSubmissionCreator` |
| `Application\UseCase\CompleteWizard\CompleteWizard` | removed: this service is now the message `Submission\Application\Message\CompleteWizard`, handled by `CompleteWizardHandler` |
| `Application\UseCase\CompleteWizard\CompleteWizardRequest` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\UseCase\CompleteWizard\CompleteWizardResult` | `Submission\Application\Completion\CompleteWizardResult` |
| `Application\View\WizardRenderVariant` | `Form\Domain\Model\WizardRenderVariant` |
| `Domain\Contract\Factory\WizardFieldFactoryInterface` | removed: `new WizardField($uuid)` |
| `Domain\Contract\Factory\WizardStepFactoryInterface` | removed: `new WizardStep($uuid)` |
| `Domain\Contract\Factory\WizardStepFieldFactoryInterface` | removed: `new WizardStepField($step, $field, $uuid)` |
| `Domain\Contract\Factory\WizardSubmissionFactoryInterface` | `Submission\Domain\Model\WizardSubmissionFactoryInterface` |
| `Domain\Contract\FieldType\AdminComplexityAwareInterface` | `Form\Domain\FieldType\AdminComplexityAwareInterface` |
| `Domain\Contract\FieldType\PriceAwareFieldTypeHandlerInterface` | `Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\ReceiptAwareFieldTypeHandlerInterface` | `Form\Domain\FieldType\ReceiptAwareFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\ReceiptTriggeringFieldTypeHandlerInterface` | `Form\Domain\FieldType\ReceiptTriggeringFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\WizardFieldTypeHandlerInterface` | `Form\Domain\FieldType\WizardFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\WizardFieldTypeRegistryInterface` | `Form\Domain\FieldType\WizardFieldTypeRegistryInterface` |
| `Domain\Contract\Model\WizardFieldInterface` | `Form\Domain\Model\WizardField` (no interface) |
| `Domain\Contract\Model\WizardFormInterface` | `Form\Domain\Model\WizardFormInterface` |
| `Domain\Contract\Model\WizardReceiptInterface` | `Form\Domain\Receipt\WizardReceiptInterface` |
| `Domain\Contract\Model\WizardStepFieldInterface` | `Form\Domain\Model\WizardStepField` (no interface) |
| `Domain\Contract\Model\WizardStepInterface` | `Form\Domain\Model\WizardStep` (no interface) |
| `Domain\Contract\Model\WizardSubmissionInterface` | `Submission\Domain\Model\WizardSubmissionInterface` |
| `Domain\Contract\Payment\PaymentProviderInterface` | `Commerce\Application\Payment\PaymentProviderInterface` |
| `Domain\Contract\WizardNotifierInterface` | removed, also the tag `yiggle_form_wizard.wizard_notifier`: listen to `WizardSubmissionCompletedEvent` or add a webhook |
| `Domain\Entity\WizardField` | `Form\Domain\Model\WizardField` |
| `Domain\Entity\WizardForm` | `Form\Domain\Model\WizardForm` |
| `Domain\Entity\WizardStep` | `Form\Domain\Model\WizardStep` |
| `Domain\Entity\WizardStepField` | `Form\Domain\Model\WizardStepField` |
| `Domain\Entity\WizardSubmission` | `Submission\Domain\Model\BaseWizardSubmission` (mapped superclass); the entity is `Submission\Domain\Model\WizardSubmission` |
| `Domain\Model\ReceiptGroup` | `Form\Domain\Receipt\ReceiptGroup` |
| `Domain\Model\ReceiptGroupItem` | `Form\Domain\Receipt\ReceiptGroupItem` |
| `Domain\Model\ReceiptLine` | `Form\Domain\Receipt\ReceiptLine` |
| `Domain\Model\WizardReceipt` | `Form\Domain\Receipt\WizardReceipt` |
| `Domain\Payment\PaymentMode` | `Commerce\Domain\Model\PaymentMode` |
| `Domain\Payment\PaymentStatus` | `Commerce\Domain\Model\PaymentStatus` |
| `Infrastructure\DataStorage\MergingSessionDataStorage` | `Submission\UserInterface\Form\Flow\MergingSessionDataStorage` |
| `Infrastructure\Factory\WizardFieldFactory` | removed: `new WizardField($uuid)` |
| `Infrastructure\Factory\WizardStepFactory` | removed: `new WizardStep($uuid)` |
| `Infrastructure\Factory\WizardStepFieldFactory` | removed: `new WizardStepField($step, $field, $uuid)` |
| `Infrastructure\Factory\WizardSubmissionFactory` | `Submission\Infrastructure\Doctrine\WizardSubmissionFactory` |
| `Infrastructure\FieldType\AbstractWizardFieldTypeHandler` | `Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler` |
| `Infrastructure\FieldType\AsWizardFieldType` | `Form\Application\FieldType\AsWizardFieldType` |
| `Infrastructure\FieldType\Handler\CheckboxFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\CheckboxWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\ChoiceWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\DateFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\EmailFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\IntegerFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\NumberFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\RadioWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\RadioWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\RepeatableGroupFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TelFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TelFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TextareaFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TextFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler` |
| `Infrastructure\FieldType\WizardFieldTypeRegistry` | `Form\Application\FieldType\WizardFieldTypeRegistry` |
| `Infrastructure\Notification\EmailNotifier` | `Mail\Infrastructure\Symfony\SubmissionMailer` (inject `SubmissionMailerInterface`) |
| `Infrastructure\Payment\Attribute\AsPaymentProvider` | `Commerce\Infrastructure\Symfony\AsPaymentProvider` |
| `Infrastructure\Payment\Mollie\MollieClientFactory` | `Commerce\Infrastructure\Mollie\MollieClientFactory` |
| `Infrastructure\Payment\Provider\MollieProvider` | `Commerce\Infrastructure\Mollie\MollieProvider` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardFieldRepository` | removed: load fields through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository` | `Form\Infrastructure\Doctrine\WizardFormRepository` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardStepFieldRepository` | removed: load step fields through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardStepRepository` | removed: load steps through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository` | `Submission\Infrastructure\Doctrine\WizardSubmissionRepository` |
| `Infrastructure\Sulu\Admin\Controller\WizardFormAdminController` | `Form\UserInterface\Controller\Admin\WizardFormAdminController` |
| `Infrastructure\Sulu\Admin\Controller\WizardSubmissionExportController` | `Submission\UserInterface\Controller\Admin\WizardSubmissionExportController` |
| `Infrastructure\Sulu\Admin\FormWizardAdmin` | `Form\Infrastructure\Sulu\Admin\FormAdmin`, plus one `Admin` per context |
| `Infrastructure\Sulu\Admin\FormWizardKeys` | `Form\Application\Admin\FormAdminKeys`, plus one `<Context>AdminKeys` per context |
| `Infrastructure\Sulu\Admin\Metadata\FieldMetadataFactory` | `Form\Infrastructure\Sulu\Metadata\FieldMetadataFactory` |
| `Infrastructure\Sulu\Admin\Metadata\WizardFieldMetadataVisitor` | `Form\Infrastructure\Sulu\Metadata\WizardFieldMetadataVisitor` |
| `Infrastructure\Sulu\Admin\Provider\EmailFieldProvider` | `Form\Infrastructure\Sulu\Admin\EmailFieldProvider` |
| `Infrastructure\Sulu\Admin\Provider\PaymentProviderValuesProvider` | `Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider` |
| `Infrastructure\Sulu\Admin\Provider\RenderVariantProviderValuesProvider` | `Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider` |
| `Infrastructure\Sulu\Admin\Resource\WizardFormResource` | `Form\UserInterface\Admin\Resource\WizardFormResource` |
| `Infrastructure\Sulu\Admin\Resource\WizardStepFieldResource` | `Form\UserInterface\Admin\Resource\WizardStepFieldResource` |
| `Infrastructure\Sulu\Admin\Resource\WizardStepResource` | `Form\UserInterface\Admin\Resource\WizardStepResource` |
| `Infrastructure\Sulu\Admin\Service\WizardFormAggregateUpdater` | `Form\Application\Admin\WizardFormAggregateUpdater` |
| `Infrastructure\Sulu\Content\PropertyResolver\WizardSelectionPropertyResolver` | `Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver` |
| `Infrastructure\Sulu\Content\ResourceLoader\WizardResourceLoader` | `Form\Infrastructure\Sulu\Content\WizardResourceLoader` |
| `Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` | `Form\Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` |
| `Infrastructure\Symfony\SymfonyEventBus` | removed: inject `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` |
| `Message\ProcessSubmission` | `Submission\Application\Message\ProcessSubmission` (old name kept as `class_alias`, removed in 0.6) |
| `Presentation\Web\Controller\PaymentWebhookController` | `Commerce\UserInterface\Controller\Website\PaymentWebhookController` |
| `Presentation\Web\Controller\ReceiptPreviewController` | `Commerce\UserInterface\Controller\Website\ReceiptPreviewController` |
| `Presentation\Web\Controller\WizardContentController` | `Submission\UserInterface\Controller\Website\WizardContentController` |
| `Presentation\Web\Controller\WizardController` | `Submission\UserInterface\Controller\Website\WizardController` |
| `Presentation\Web\EventSubscriber\WizardReturnListener` | `Commerce\UserInterface\EventSubscriber\WizardReturnListener` |
| `Presentation\Web\Form\Flow\WizardFlowType` | `Submission\UserInterface\Form\Flow\WizardFlowType` |
| `Presentation\Web\Form\Receipt\ReceiptTriggerDecider` | `Commerce\UserInterface\Form\ReceiptTriggerDecider` |
| `Presentation\Web\Form\Type\DynamicWizardStepType` | `Submission\UserInterface\Form\Type\DynamicWizardStepType` |
| `Presentation\Web\Form\Type\WizardNavigatorType` | `Submission\UserInterface\Form\Type\WizardNavigatorType` |
| `Presentation\Web\Form\Type\WizardRepeatableGroupType` | `Submission\UserInterface\Form\Type\WizardRepeatableGroupType` |
| `Presentation\Web\Form\Type\WizardRepeatableRowType` | `Submission\UserInterface\Form\Type\WizardRepeatableRowType` |
| `Presentation\Web\Service\WizardRuntime` | `Submission\UserInterface\Flow\WizardRuntime` |
| `Presentation\Web\Service\WizardRuntimeResult` | `Submission\UserInterface\Flow\WizardRuntimeResult` |
| `Presentation\Web\WizardMount\HybridWizardMountResolver` | `Submission\UserInterface\WizardMount\HybridWizardMountResolver` |
| `Presentation\Web\WizardMount\WizardMount` | `Submission\UserInterface\WizardMount\WizardMount` |
| `Presentation\Web\WizardMount\WizardMountResolverInterface` | `Submission\UserInterface\WizardMount\HybridWizardMountResolver` (no interface) |
| `Support\Money\ConvertsMoney` | `Shared\Domain\Money\ConvertsMoney` |
| `Support\PHPStan\Types` | `Shared\Domain\Types` |

`YiggleFormWizardBundle` stays where it is.

### Configuration (`yiggle_form_wizard`)

| v0.4.2 | 0.5.0 |
| --- | --- |
| `enable_sulu` | unchanged |
| `notifiers.email.default_from_email`, `default_from_name` | unchanged |
| `payment.mollie.api_key`, `webhook_url_base` | `commerce.payment.mollie.…`; the old path is deprecated but still read |
| `payment.mollie.enabled` (default `true`) | `commerce.payment.mollie.enabled` (default `null`: on when an API key is set; `true` without a key is a configuration error) |

New options, all with defaults: `objects`, `mail`, `uploads`, `limits`, `theme`, `page_template`, `processing`, `capacity`, `retention`, `spam_protection` (honeypot and rate limits on by default), `captcha`, `commerce.enabled`, `commerce.payment.fake`. Run `bin/console config:dump-reference yiggle_form_wizard` for the full tree.

### Templates

| v0.4.2 | 0.5.0 |
| --- | --- |
| `components/wizard/_widget.html.twig`, `_widget_inner.html.twig`, `_header.html.twig`, `_fields.html.twig`, `_actions.html.twig`, `_sidebar.html.twig`, `_success.html.twig`, `_summary_details.html.twig` | `submission/wizard/…` |
| `components/wizard/_content.html.twig` | removed: `submission/wizard/_step_intro.html.twig` renders the step title and intro |
| `components/wizard/variants/card.html.twig`, `inline.html.twig` | `submission/wizard/variants/…` |
| `components/wizard/_receipt.html.twig` | `commerce/wizard/_receipt.html.twig` |
| `components/wizard/_receipt_mobile_body.html.twig` | `commerce/wizard/_receipt_mobile.html.twig` |
| `form/wizard_theme.html.twig` | `submission/form/wizard_theme.html.twig` |
| `pages/wizard_page.html.twig` | `submission/pages/wizard_page.html.twig` |
| `streams/validation/field.stream.html.twig` | `submission/streams/validation/field.stream.html.twig` |
| `streams/receipt/update.stream.html.twig` | `commerce/streams/receipt/update.stream.html.twig` |
| `emails/wizard_mail.html.twig` | `mail/emails/wizard_mail.html.twig` (plus a new `wizard_mail.txt.twig`) |

The markup changed with the move: copy the new template and apply your changes again instead of renaming your override. These CSS classes are gone: `yw-content`, `yw-header-top`, `yw-progress-fill`, `yw-receipt-head`, `yw-receipt-toggle`, `yw-mobile-total-label`.

### Translation keys

Every key got a context prefix. Apply the first row that matches, in this order. The domain names (`yiggle_form_wizard`, `admin`) and the `yiggle_form_wizard.` root stay the same.

Website (`translations/yiggle_form_wizard.*.yaml`):

| v0.4.2 (`yiggle_form_wizard.`) | 0.5.0 (`yiggle_form_wizard.`) |
| --- | --- |
| `wizard.receipt.discount` | `commerce.receipt.discount` |
| `wizard.discount_code`, `wizard.discount_code_help` | `commerce.discount_code.label`, `commerce.discount_code.help` |
| `wizard.receipt.*` | `form.receipt.*` |
| `wizard.*` | `submission.wizard.*` |
| `validation.age.*`, `validation.repeatable_group.*` | `form.validation.age.*`, `form.validation.repeatable_group.*` |
| `validation.file.*` | `upload.validation.*` |
| `validation.discount_*` | `commerce.validation.discount_*` |
| `validation.*` | `submission.validation.*` |
| `capacity.*` | `submission.capacity.*` |
| `submission_status.*` | `submission.status.*` |
| `export.yes`, `export.no` | `form.value.yes`, `form.value.no` |
| `export.payment_status` | `commerce.csv.payment_status` |
| `export.*` | `submission.csv.*` |
| `admin.field.tel.invalid_format`, `admin.field.email.invalid_format` | `form.validation.tel_format`, `form.validation.email_format` |
| `admin.field.date.*`, `admin.field.range.*` | `form.validation.date.*`, `form.validation.range.*` |
| `field.checkbox.receipt.default_label` | `form.receipt.checkbox_label` |
| `field.radio.receipt.true_label`, `false_label` | `form.receipt.radio_yes`, `form.receipt.radio_no` |
| `field.choice.select_option` | `form.choice.select_option` |
| `file_upload.*` | `upload.*` |
| `email.status.*`, `email.status_mail.*` | `commerce.payment_status.*`, `commerce.status_mail.*` |
| `email.pay_now`, `email.payment_status` | `commerce.mail.pay_now`, `commerce.mail.payment_status` |
| `email.*` | `mail.*` |
| `payment.*`, `payment_fake.*`, `payment_retry.*` | `commerce.payment.*`, `commerce.payment_fake.*`, `commerce.payment_retry.*` |

Removed without a successor: the text now comes from the form settings, the validator or the admin domain:
`choice.placeholder`, `current_step`, `dynamic_form_wizard`, `enabled`, `field.expanded`, `field.max`, `field.min`, `field.multiple`, `field.options`, `field.placeholder`, `field.rows`, `field.type.checkbox`, `field.type.choice`, `field.type.date`, `field.type.email`, `field.type.integer`, `field.type.tel`, `field.type.text`, `field.type.textarea`, `field.width`, `fields`, `form_wizard.navigation`, `form_wizard.success`, `mail.admin.default_subject`, `navigation.forms`, `payment_mode`, `payment.redirecting`, `receipt.empty`, `receipt.success.cta`, `receipt.title`, `receipt.total`, `step`, `step_title`, `steps`, `submit_label`, `success_text`, `success.link_label`, `title`, `validation.email_invalid`, `validation.max_number`, `validation.min_number`, `validation.must_accept`, `website_configuration`, `webspace`, `wizard.back_home`, `wizard.current_step`, `wizard.default_title`, `wizard.payment.redirecting`, `wizard.step`, `wizard.step_instruction`, `wizard.steps`, `wizard.success_default_text`, `wizard.success_title`, `wizard.success.cta`, `wizard.success.text`, `wizard.success.title`, `wizard.summary.subtitle`, `wizard.summary.title`.

Admin (`translations/admin.*.yaml`):

| v0.4.2 (`yiggle_form_wizard.`) | 0.5.0 (`yiggle_form_wizard.`) |
| --- | --- |
| `admin.choices.*` | `form.email.choices.*` |
| `admin.field.*`, `admin.email.*`, `admin.condition.*`, `admin.mail_variables.*` | `form.field.*`, `form.email.*`, `form.condition.*`, `form.mail_variables.*` |
| `admin.show_receipt`, `admin.payment_mode`, `admin.payment_provider*`, `admin.fixed_amount`, `admin.currency`, `admin.payment_pending*`, `admin.payment_failed*`, `admin.discount_codes_enabled*` | `commerce.` + the same rest |
| `admin.retention.*` | `submission.retention.*` |
| `admin.test_mail.*`, `admin.mail_preview.*` | `mail.test_mail.*`, `mail.preview.*` |
| `admin.webhooks.*` | `webhook.settings.*` |
| other `admin.*` | `form.*` |
| `discount_codes.*` | `commerce.discount_codes.*` |
| `submissions.*` | `submission.*` |
| `export.*` | `submission.export.*` |
| `webhook_attempts.*` | `webhook.attempts.*` |
| `navigation.processing` | `processing.navigation` |
| `forms`, `navigation.*`, `tabs.*`, `choices.*` | `form.` + the same key |
| `processing.*` | unchanged |

### Events

The event names are the same; only the namespaces moved (see Classes). Listeners that type-hint the class only need the new `use` statement.

| Event (0.5.0) | Payload change since v0.4.2 |
| --- | --- |
| `Submission\Application\Event\WizardSubmissionCreatedEvent` | none |
| `Submission\Application\Event\WizardSubmissionCompletedEvent` | none |
| `Submission\Application\Event\WizardCompletedEvent` | none |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent` | adds `SubmissionPayment $payment` |
| `Commerce\Domain\Event\WizardPaymentFailedEvent` | adds `?SubmissionPayment $payment` (default `null`) |

### Messenger

| Message (0.5.0) | v0.4.2 | Routing |
| --- | --- | --- |
| `Submission\Application\Message\ProcessSubmission` | `Message\ProcessSubmission` (alias until 0.6, so queued messages still arrive) | async; rename the class in your `routing` |
| `Mail\Application\Message\SendStatusMail` | new | async (the payment reminder is a delayed message) |
| `Webhook\Application\Message\SendWebhook` | new | async |
| `Submission\Application\Message\CompleteWizard` | new; replaces `WizardManager` | must stay synchronous: do not route it, also not through `'*'` |
| `Submission\Application\Message\PurgeExpiredSubmissions` | new | Scheduler message; leave it on the scheduler transport |

v0.4.2 handled `ProcessSubmission` in `Application\MessageHandler\ProcessSubmissionHandler`. 0.5.0 sends the mails in `Mail\Application\MessageHandler\SendConfirmationMailsHandler`.

### Stimulus controllers

| v0.4.2 | 0.5.0 |
| --- | --- |
| `controllers.json`: `form-validation` and `receipt-trigger`, both `enabled: false` | `condition`, `field-validation`, `receipt-trigger`, `repeatable` (eager) and `captcha` (lazy), all enabled |
| `controllers/field_validation_controller.js` | `controllers/submission/field_validation_controller.js` |
| `controllers/receipt_trigger_controller.js` | `controllers/commerce/receipt_trigger_controller.js` |
| `controllers/yw_repeatable_controller.js` | `controllers/submission/repeatable_controller.js` |

In v0.4.2, `controllers.json` named the validation controller `form-validation` while the templates used `field-validation`. Hosts that patched this by hand can drop the patch. Hosts that registered controllers themselves with `app.register()` can remove that, because Symfony UX loads them from `controllers.json`.

### Sulu admin JavaScript

`admin/index.js` stays the entry point and the registry key `yiggle_form_wizard.export` is unchanged. `admin/toolbarActions/ExportToolbarAction.js` moved to `admin/submission/ExportToolbarAction.js`. New registrations: field types `fw_condition`, `fw_uuid`, `fw_mail_subject`, `fw_mail_text`; toolbar actions `yiggle_form_wizard.test_mail`, `mail_preview`, `open_submission`, `resend_confirmation`, `retry_failed_message`; view `yiggle_form_wizard.processing_overview`; a CKEditor plugin for mail variables. Rebuild the admin after upgrading.


## 0.7.0: bounded contexts (FW-703)

`src/` moves to bounded contexts as vertical slices (ADR 013). Each step adds its classes to the mapping below.

### Upgrade steps

Upgrading from 0.6 to 0.7.0 covers FW-701, FW-702 and FW-703. Work through the list in order; the sections below
hold the details.

1. **Drain Messenger before deploying.** Stop the workers and let the async transports run empty
   (`bin/console messenger:stats` shows 0), including `failed`. Old message class names stay deliverable through
   `class_alias` until 0.8, but handlers, routing and payloads changed in this release; an empty queue avoids
   replaying 0.6 messages against 0.7 code. Restart the workers after the deploy.
2. **Messenger routing.** Route the new class names; routing matches the real class, so old names no longer route:

   | Before (`Yiggle\FormWizardBundle\…`) | Now |
   | --- | --- |
   | `Message\ProcessSubmission` | `Submission\Application\Message\ProcessSubmission` |
   | `Message\PurgeExpiredSubmissions` | `Submission\Application\Message\PurgeExpiredSubmissions` |
   | `Message\SendStatusMail` | `Mail\Application\Message\SendStatusMail` |
   | `Message\SendWebhook` | `Webhook\Application\Message\SendWebhook` |

3. **Configuration.** Move `payment` under `commerce` and set `commerce.enabled` explicitly (FW-702). Replacing the
   form or submission entity is optional (`objects.{form,submission}`, FW-703f).
4. **Database.** Back up first. Register the bundle's migrations path once (see README, *Database*) and run
   `doctrine:migrations:migrate`. Do not run `doctrine:migrations:diff` for the bundle tables, before or after:
   the bundle migrations own them (FW-800). Two migrations run:
   - `Version20260401000000`, the v0.4.2 baseline: skips itself because `fw_forms` exists;
   - `Version20261125120000`, the upgrade to 0.5.0: renames camelCase columns (Doctrine's `default` naming
     strategy) to the explicit snake_case names (FW-801), adds the new columns and tables, moves the payment and
     lifecycle data (details below) and drops the old payment columns. Each step checks the database first, so it
     also completes a schema you partly generated yourself. It cannot be rolled back: restore the backup instead.

   **Pre-release installs only.** If you ran the unreleased bundle migrations `Version20261124000000`,
   `Version20261125000000` or `Version20261125000001`, `doctrine:migrations:status` lists them as *executed
   unavailable*. Remove their version rows (the upgrade migration skips what they already did):

   ```bash
   bin/console doctrine:migrations:version 'Yiggle\FormWizardBundle\Migrations\Version20261124000000' --delete --no-interaction
   bin/console doctrine:migrations:version 'Yiggle\FormWizardBundle\Migrations\Version20261125000000' --delete --no-interaction
   bin/console doctrine:migrations:version 'Yiggle\FormWizardBundle\Migrations\Version20261125000001' --delete --no-interaction
   ```

   A host migration that touches `fw_*` tables runs before the bundle ones (`DoctrineMigrations\` sorts before
   `Yiggle\`), so on a fresh database it must skip when `fw_forms` does not exist yet. Afterwards
   `doctrine:schema:validate` reports the mapping and database in sync.
5. **PHP code.** Update imports with the class mapping below; check *Removed* and the changed interfaces per step.
   Run `composer dump-autoload` (an optimized classmap still points to the old paths) and clear the cache.
6. **Sulu page templates.** Point `<controller>` to the new `WizardContentController` (see below).
7. **Templates.** Move overrides in `templates/bundles/YiggleFormWizardBundle/` to the per-context paths (FW-703h1)
   and rename website translation keys (FW-703g3b). Admin translation keys changed too (FW-703g3a).
8. **Frontend.** Stimulus identifiers are unchanged; only direct imports move (FW-703h2). Rebuild the Sulu admin,
   refreshing a copied `file:` package first (FW-703h3).

### Moved classes

| Before | Now |
| --- | --- |
| `Support\Money\ConvertsMoney` | `Shared\Domain\Money\ConvertsMoney` |
| `Support\PHPStan\Types` | removed from the package (dev tooling only) |
| `Domain\Entity\DiscountCode`, `SubmissionPayment` | `Commerce\Domain\Model\…` |
| `Domain\Model\Discount\AppliedDiscount`, `DiscountType` | `Commerce\Domain\Model\…` |
| `Domain\Model\Form\PaymentSettings` | `Commerce\Domain\Model\PaymentSettings` |
| `Domain\Payment\PaymentMode`, `PaymentStatus` | `Commerce\Domain\Model\…` |
| `Application\Commerce\Contract\DiscountCodeRepositoryInterface` | `Commerce\Domain\Repository\DiscountCodeRepositoryInterface` |
| `Application\Event\WizardPaymentFailedEvent`, `WizardPaymentInitiatedEvent` | `Commerce\Domain\Event\…` |
| `Domain\Contract\Payment\PaymentProviderInterface` | `Commerce\Application\Payment\PaymentProviderInterface` |
| `Application\Commerce\Contract\PaymentRetryUrlGeneratorInterface`, `WizardPaymentInitiatorInterface` | `Commerce\Application\Payment\…` |
| `Application\Commerce\Payment\…` (initiator, registry, status processor, exceptions) | `Commerce\Application\Payment\…` |
| `Application\Commerce\PaymentCompletionGate` | `Commerce\Application\Payment\PaymentCompletionGate` |
| `Application\Commerce\PaymentMailTypes` | `Commerce\Application\Mail\PaymentMailTypes` |
| `Application\Commerce\Discount\…`, `Application\Commerce\Pricing\…` | `Commerce\Application\Discount\…`, `Commerce\Application\Pricing\…` |
| `Infrastructure\Commerce\Payment\Attribute\AsPaymentProvider` | `Commerce\Infrastructure\Symfony\AsPaymentProvider` |
| `Infrastructure\Commerce\Payment\Fake\FakePaymentProvider` | `Commerce\Infrastructure\Fake\FakePaymentProvider` |
| `Infrastructure\Commerce\Payment\Mollie\…` | `Commerce\Infrastructure\Mollie\…` |
| `Infrastructure\Commerce\Persistence\DiscountCodeRepository` | `Commerce\Infrastructure\Doctrine\DiscountCodeRepository` |
| `Infrastructure\Commerce\Sulu\Provider\PaymentProviderValuesProvider` | `Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider` |
| `Infrastructure\Maker\MakeWizardPaymentProvider` | `Commerce\Infrastructure\Maker\MakeWizardPaymentProvider` |
| `Presentation\Web\Commerce\Security\PaymentRetryUrlGenerator` | `Commerce\Infrastructure\Symfony\PaymentRetryUrlGenerator` |
| `Infrastructure\Commerce\Sulu\Controller\DiscountCodeAdminController` | `Commerce\UserInterface\Controller\Admin\DiscountCodeAdminController` |
| `Presentation\Web\Commerce\Controller\…` | `Commerce\UserInterface\Controller\Website\…` |
| `Presentation\Web\Commerce\EventSubscriber\WizardReturnListener` | `Commerce\UserInterface\EventSubscriber\WizardReturnListener` |
| `Presentation\Web\Commerce\Form\DiscountCodeField`, `ReceiptTriggerDecider` | `Commerce\UserInterface\Form\…` |
| `Domain\Entity\WizardForm`, `WizardStep`, `WizardField`, `WizardStepField` | `Form\Domain\Model\…` |
| `Domain\Contract\Model\WizardFormInterface` | `Form\Domain\Model\WizardFormInterface` |
| `Domain\Model\Form\AvailabilitySettings`, `CompletionMessages`, `MailSettings` | `Form\Domain\Model\…` |
| `Domain\Model\FieldConfig` | `Form\Domain\Model\FieldConfig` |
| `Application\View\WizardRenderVariant` | `Form\Domain\Model\WizardRenderVariant` |
| `Domain\Model\Condition\…` | `Form\Domain\Condition\…` |
| `Domain\Contract\ConditionEvaluatorInterface` | `Form\Domain\Condition\ConditionEvaluatorInterface` |
| `Application\Service\ConditionEvaluator` | `Form\Application\Condition\ConditionEvaluator` |
| `Domain\Contract\FieldType\…` | `Form\Domain\FieldType\…` |
| `Domain\Contract\Model\WizardReceiptInterface`, `Domain\Model\WizardReceipt`, `ReceiptGroup`, `ReceiptGroupItem`, `ReceiptLine` | `Form\Domain\Receipt\…` |
| `Domain\Model\Vat\VatPart`, `VatRate` | `Form\Domain\Vat\…` |
| `Application\Contract\WizardFormRepositoryInterface` | `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Application\Contract\PriceCalculatorInterface`, `Application\Service\NullPriceCalculator` | `Form\Application\Pricing\…` |
| `Application\Service\WizardDefinitionValidator`, `PriceValueProblems`, `Application\Contract\WizardDefinitionCheckInterface`, `Application\Exception\InvalidWizardDefinition` | `Form\Application\Validation\…` |
| `Application\DTO\Admin\…` | `Form\Application\Admin\…` |
| `Infrastructure\Sulu\Admin\Service\WizardFormAdminSectionInterface` | `Form\Application\Admin\WizardFormAdminSectionInterface` |
| `Infrastructure\FieldType\AsWizardFieldType`, `WizardFieldTypeRegistry` | `Form\Application\FieldType\…` |
| `Infrastructure\FieldType\AbstractWizardFieldTypeHandler`, `Infrastructure\FieldType\Handler\…` | `Submission\UserInterface\FieldType\…` (the website form they build belongs to Submission) |
| `Infrastructure\Maker\MakeWizardFieldType` | `Form\Infrastructure\Maker\MakeWizardFieldType` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository` | `Form\Infrastructure\Doctrine\WizardFormRepository` (inject `WizardFormRepositoryInterface`) |
| `Infrastructure\Persistence\Doctrine\Repository\WizardStepRepository`, `WizardFieldRepository`, `WizardStepFieldRepository` | removed, see FW-703c3 |
| `Infrastructure\Sulu\Admin\Metadata\ConditionFieldMetadataFactory`, `FieldMetadataFactory`, `WizardFieldMetadataVisitor` | `Form\Infrastructure\Sulu\Metadata\…` |
| `Infrastructure\Sulu\Admin\Resource\…` | `Form\UserInterface\Admin\Resource\…` |
| `Infrastructure\Sulu\Admin\Service\WizardFormAdminSections`, `WizardFormAggregateUpdater` | `Form\Application\Admin\…` |
| `Infrastructure\Sulu\Admin\Provider\RenderVariantProviderValuesProvider` | `Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider` |
| `Infrastructure\Sulu\Admin\Controller\WizardFormAdminController` | `Form\UserInterface\Controller\Admin\WizardFormAdminController` |
| `Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` | `Form\Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` |
| `Domain\Entity\WizardSubmission`, `Domain\Contract\Model\WizardSubmissionInterface`, `Domain\Contract\Factory\WizardSubmissionFactoryInterface`, `Domain\Submission\SubmissionStatus` | `Submission\Domain\Model\…` |
| `Application\Contract\WizardSubmissionRepositoryInterface` | `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` |
| `Application\Contract\WizardFormProviderInterface` | `Submission\Application\Provider\WizardFormProviderInterface` |
| `Application\Contract\CapacityCounterInterface`, `Application\Service\CapacityService`, `Application\Exception\CapacityExceeded` | `Submission\Application\Capacity\…` |
| `Application\Contract\CaptchaVerifierInterface`, `Application\Security\…` | `Submission\Application\Security\…` |
| `Application\Contract\CompletionGateInterface`, `WizardCompletionInterface`, `Application\Data\CompletionStatus`, `Application\Exception\CompletionStartFailed`, `Application\Service\DirectCompletionGate`, `WizardCompletionState`, `WizardManager`, `Application\UseCase\CompleteWizard\…` | `Submission\Application\Completion\…` |
| `Application\Contract\WizardSubmissionCreatorInterface`, `SubmittedDataProcessorInterface`, `Application\Service\WizardSubmissionCreator`, `Application\Data\WizardFlowData` | `Submission\Application\Flow\…` |
| `Application\Event\WizardCompletedEvent`, `WizardSubmissionCompletedEvent`, `WizardSubmissionCreatedEvent` | `Submission\Application\Event\…` |
| `Application\Export\…` | `Submission\Application\Export\…` |
| `Application\Service\FieldValueMapper`, `FieldValueMapperInterface` | `Submission\Application\FieldValue\…` |
| `Application\Service\ReceiptResolver` | `Submission\Application\Receipt\ReceiptResolver` |
| `Application\Privacy\PersonalDataSectionInterface` | `Submission\Application\Privacy\PersonalDataSectionInterface` |
| `Infrastructure\Sulu\Admin\Service\SubmissionDetailContributorInterface` | `Submission\Application\Admin\SubmissionDetailContributorInterface` |
| `Message\ProcessSubmission`, `PurgeExpiredSubmissions` | `Submission\Application\Message\…` (old names kept as `class_alias` until 0.8) |
| `Application\MessageHandler\ProcessSubmissionHandler` | `Mail\Application\MessageHandler\SendConfirmationMailsHandler` (FW-703e1) |
| `Infrastructure\Scheduler\…` | `Submission\Infrastructure\Scheduler\…` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository`, `SubmissionListFilter`, `Infrastructure\Persistence\Doctrine\DoctrineCapacityCounter`, `DoctrineWizardFormProvider`, `SubmissionPurger`, `Infrastructure\Factory\WizardSubmissionFactory` | `Submission\Infrastructure\Doctrine\…` |
| `Infrastructure\Captcha\TurnstileCaptchaVerifier` | `Submission\Infrastructure\Captcha\TurnstileCaptchaVerifier` |
| `Infrastructure\DataStorage\MergingSessionDataStorage` | `Submission\UserInterface\Form\Flow\MergingSessionDataStorage` |
| `Infrastructure\Export\XlsxWriter` | `Submission\Infrastructure\Export\XlsxWriter` |
| `Infrastructure\Console\PurgeSubmissionsCommand`, `PersonalDataCommand` | `Submission\Infrastructure\Console\…` |
| `Infrastructure\Sulu\Admin\Export\ExportFilterFactory`, `Infrastructure\Sulu\Admin\Service\SubmissionDetailBuilder` | `Submission\Infrastructure\Sulu\Admin\…` |
| `Infrastructure\Sulu\Admin\Controller\WizardSubmissionAdminController`, `WizardSubmissionExportController` | `Submission\UserInterface\Controller\Admin\…` |
| `Presentation\Web\Controller\WizardController`, `WizardContentController` | `Submission\UserInterface\Controller\Website\…` |
| `Presentation\Web\Form\…` | `Submission\UserInterface\Form\…` |
| `Presentation\Web\Security\SpamGuard` | `Submission\UserInterface\Security\SpamGuard` |
| `Presentation\Web\Service\WizardPrefill`, `WizardRuntime`, `WizardRuntimeResult` | `Submission\UserInterface\Flow\…` |
| `Presentation\Web\Twig\…` | `Submission\UserInterface\Twig\…` |
| `Presentation\Web\WizardMount\…` | `Submission\UserInterface\WizardMount\…` |
| `Application\Service\CommerceFeature`, `Application\Contract\FormPaymentProfileInterface` | `Form\Application\Commerce\…` |
| `Infrastructure\Sulu\Content\ResourceLoader\WizardResourceLoader`, `…\PropertyResolver\WizardSelectionPropertyResolver` | `Form\Infrastructure\Sulu\Content\…` |
| `Infrastructure\Sulu\Admin\Metadata\CommerceMetadataVisitor` | split into `Form\Infrastructure\Sulu\Metadata\CommerceFormMetadataVisitor` and `Submission\Infrastructure\Sulu\Metadata\CommerceSubmissionListMetadataVisitor` |
| `Infrastructure\Sulu\Admin\FormWizardKeys` | removed: use `FormAdminKeys`, `FormAdminPermissions`, `SubmissionAdminKeys`, `ProcessingAdminKeys`, `WebhookAdminKeys` (`<Context>\Application\Admin`) |
| `Infrastructure\Console\DebugFormWizardCommand`, `ValidateFormsCommand` | `Form\Infrastructure\Console\…` (command names unchanged) |
| `Infrastructure\Console\DebugSectionInterface` | `Form\Application\Debug\DebugSectionInterface` |
| `Infrastructure\Symfony\Routing\FormWizardRouteLoader` | `Shared\Infrastructure\Symfony\Routing\FormWizardRouteLoader` |
| `Infrastructure\Symfony\DependencyInjection\Compiler\…` | `Shared\Infrastructure\Symfony\DependencyInjection\Compiler\…` |

Custom payment providers: update the `AsPaymentProvider`, `PaymentProviderInterface`, `SubmissionPayment` and
`PaymentStatus` imports. Custom field types: update the `AsWizardFieldType`, `AbstractWizardFieldTypeHandler` and
field type interface imports. Database tables and columns do not change.

Sulu page templates that use the wizard content controller must point `<controller>` to
`Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website\WizardContentController::indexAction`.
Messenger routing must use the new class name of `ProcessSubmission`: routing matches the object's real class, so the
old name no longer routes it. The alias only keeps already queued messages deliverable.

### Public API marked (FW-703i4)

Every class, interface and enum is now tagged `@api` or `@internal` (ADR 007, ADR 013 §6). `@api` covers what
`docs/extension-points.md` tells hosts to use, plus each bundle type that appears in those types' public signatures:

- attributes and keys: `AsWizardFieldType`, `AsPaymentProvider`, `CoreFieldType`;
- field types: `WizardFieldTypeHandlerInterface`, its capability interfaces (`Prefillable…`, `DisplayOnly…`,
  `FixedValue…`, `PriceAware…`, `ReceiptAware…`, `ReceiptTriggering…`, `AdminComplexityAwareInterface`) and
  `AbstractWizardFieldTypeHandler`;
- `PaymentProviderInterface`;
- models: `WizardFormInterface`, `WizardSubmissionInterface`, `BaseWizardForm`, `BaseWizardSubmission`, their factory
  and repository interfaces, the default repositories `WizardFormRepository` / `WizardSubmissionRepository` (to
  extend), and the value objects and enums those return (steps, fields, settings, conditions, webhooks, statuses);
- hooks: `WizardFormAdminSectionInterface`, `WizardFormListColumnInterface`, `SubmissionListColumnInterface`,
  `CompletionGateInterface`, `LifecycleMailTypeProviderInterface`, `LifecycleMailTypeInterface`,
  `SubmissionMailerInterface`, `PersonalDataSectionInterface`, `CaptchaVerifierInterface`,
  `ConditionEvaluatorInterface`, `WizardFormProviderInterface`;
- events: `WizardSubmissionCreatedEvent`, `WizardSubmissionCompletedEvent`, `WizardPaymentInitiatedEvent`,
  `WizardPaymentFailedEvent` (and `SubmissionPayment`, which it carries).

Everything else is `@internal` and may change in any release, including the tagged hooks that only the bundle's own
contexts implement (export columns, webhook fields, detail contributors, processing signals, mail context, definition
checks). `PaymentProviderValuesProvider`, `RenderVariantProviderValuesProvider`, `WizardResourceLoader` and
`ProcessSubmission` are now `final`.

### Form no longer holds its submissions (FW-703i2b)

- `WizardFormInterface`/`BaseWizardForm` lost `getSubmissions()`, `addSubmission()` and `removeSubmission()`, and
  `BaseWizardSubmission::$form` is no longer `inversedBy`. Query submissions through
  `WizardSubmissionRepositoryInterface::iterateByFormUuid()` or `WizardFormProviderInterface::getSubmissions()`.
- Removing a form still removes its submissions, now through
  `Submission\Infrastructure\Doctrine\RemoveFormSubmissionsListener` (Doctrine `preRemove`), which also deletes
  their uploaded files. No schema change.

### Admin hooks instead of cross-context calls (FW-703i2a1)

- `Submission\Application\Admin\SubmissionAdminQueryInterface` lost `notificationsFor()` and `sentAt()`; they
  moved to `Mail\Application\Port\SentMailQueryInterface` (`sentFor()`, `sentAt()`).
- `SubmissionDetailBuilder::build()` no longer takes the `$notifications` argument. Sent mails reach the timeline
  through `Mail\Application\Admin\SentMailDetailContributor`, a `SubmissionDetailContributorInterface`.
- The `email` and `confirmation` columns of the submissions list come from the new tagged hook
  `Submission\Application\Admin\SubmissionListColumnInterface`; the `places` column of the forms list from
  `Form\Application\Admin\WizardFormListColumnInterface`. Both are autoconfigured.
- `POST /admin/api/fw/submissions/{uuid}/resend-confirmation` (route `fw_submissions_resend_confirmation`) moved to
  `Mail\UserInterface\Controller\Admin\ConfirmationResendAdminController`; path, name and permission are unchanged.
- `Commerce\UserInterface\Controller\Website\FakePaymentController` moved to
  `Commerce\Infrastructure\Fake\FakePaymentController` and is only registered and routed when the fake provider is
  enabled.
- `Commerce\Domain\Repository\DiscountCodeRepositoryInterface` gained `save()`, `remove()`, `findByUuid()` and
  `findPage()`; custom implementations must add them.

### PHPStan level 8 (FW-703i1)

- `Commerce\Application\Payment\WizardPaymentInitiatorInterface::startPayment()` returns `string` (the checkout
  URL) instead of `?string`; it already threw on failure. Custom implementations must return a URL or throw.
- `MollieProvider` throws a `LogicException` instead of a fatal error when it is used without an API client.
- A field without a label falls back to its name on receipt lines and in the admin step field resource.

### Sulu admin JavaScript per context (FW-703h3)

`admin/index.js` stays the entry point and registers everything, so hosts that import it need no change; rebuild the
admin (refresh a copied `file:` package first). Registry keys (`fw_condition`, `yiggle_form_wizard.export`, …) do not
change. Each context now exports its own `register<Context>()` (`registerForm`, `registerSubmission`, `registerMail`,
`registerProcessing`) from `admin/<context>/index.js`. Only direct imports of single modules need the new paths:

| Before | Now |
| --- | --- |
| `admin/fields/ConditionBuilder.js`, `conditionSources.js`, `UuidField.js` | `admin/form/…` |
| `admin/blockPreviewTransformers/ConditionBlockPreviewTransformer.js` | `admin/form/…` |
| `admin/fields/Mail*.js`, `VariablePicker.js`, `mailVariables.js` | `admin/mail/…` |
| `admin/toolbarActions/TestMailToolbarAction.js`, `MailPreview*.js` | `admin/mail/…` |
| `admin/toolbarActions/Export*.js`, `OpenSubmissionToolbarAction.js`, `SubmissionOverlay.js`, `ResendConfirmationToolbarAction.js` | `admin/submission/…` |
| `admin/toolbarActions/RetryFailedMessageToolbarAction.js`, `admin/views/ProcessingOverview.js` | `admin/processing/…` |

### Stimulus controllers per context (FW-703h2)

Controller identifiers do not change, so markup and `assets/controllers.json` keep working. Only direct imports
(manual `app.register()`) need the new paths:

| Before | Now |
| --- | --- |
| `controllers/condition_controller.js`, `condition_rules.js` | `controllers/submission/…` |
| `controllers/field_validation_controller.js` | `controllers/submission/field_validation_controller.js` |
| `controllers/captcha_controller.js` | `controllers/submission/captcha_controller.js` |
| `controllers/yw_repeatable_controller.js` | `controllers/submission/repeatable_controller.js` |
| `controllers/receipt_trigger_controller.js` | `controllers/commerce/receipt_trigger_controller.js` |

### Templates per context (FW-703h1)

Bundle templates live under `templates/<context>/`. Move overrides in `templates/bundles/YiggleFormWizardBundle/` and update `@YiggleFormWizard/…` includes:

| Before | Now |
| --- | --- |
| `components/FormWizard.html.twig` | `submission/wizard/FormWizard.html.twig` |
| `components/wizard/_widget.html.twig`, `_widget_inner.html.twig`, `_header.html.twig`, `_step_intro.html.twig`, `_fields.html.twig`, `_actions.html.twig`, `_sidebar.html.twig`, `_success.html.twig`, `_summary_details.html.twig`, `_unavailable.html.twig` | `submission/wizard/…` |
| `components/wizard/variants/*.html.twig` | `submission/wizard/variants/*.html.twig` |
| `components/wizard/captcha/_turnstile.html.twig` | `submission/wizard/captcha/_turnstile.html.twig` |
| `components/wizard/_receipt.html.twig`, `_receipt_mobile.html.twig`, `_payment_result.html.twig` | `commerce/wizard/…` |
| `form/wizard_theme.html.twig` | `submission/form/wizard_theme.html.twig` |
| `pages/wizard_page.html.twig` | `submission/pages/wizard_page.html.twig` |
| `pages/_standalone.html.twig` | `shared/pages/_standalone.html.twig` |
| `streams/validation/field.stream.html.twig` | `submission/streams/validation/field.stream.html.twig` |
| `streams/receipt/update.stream.html.twig` | `commerce/streams/receipt/update.stream.html.twig` |
| `payment/fake.html.twig`, `payment/retry.html.twig` | `commerce/payment/…` |
| `emails/wizard_mail.html.twig`, `wizard_mail.txt.twig` | `mail/emails/…` |

Custom render variants (`WizardRenderVariant`) are looked up in `submission/wizard/variants/<variant>.html.twig`.

### Website translation keys prefixed per context (FW-703g3b)

Every key in the `yiggle_form_wizard` translation domain now starts with its context:
`yiggle_form_wizard.{form,submission,commerce,mail,upload}.*`. Hosts that override website translations, or use these
keys in their own Twig, must rename them:

| Old key (`yiggle_form_wizard.`) | New key (`yiggle_form_wizard.`) |
|---|---|
| `wizard.{prev,next,finish,reset,progress,step_done,row_add,row_label,remove_row}`, `wizard.summary.*` | `submission.wizard.*` |
| `validation.{required,rate_limited,captcha,option_unavailable}` | `submission.validation.*` |
| `capacity.*` | `submission.capacity.*` |
| `submission_status.*` | `submission.status.*` |
| `export.{date,reference_id,total_paid,total_excl_vat,vat,status,row_price}` | `submission.csv.*` |
| `validation.age.*`, `validation.repeatable_group.*` | `form.validation.age.*`, `form.validation.repeatable_group.*` |
| `admin.field.date.*`, `admin.field.range.*` | `form.validation.date.*`, `form.validation.range.*` |
| `admin.field.tel.invalid_format`, `admin.field.email.invalid_format` | `form.validation.tel_format`, `form.validation.email_format` |
| `wizard.receipt.*` (except `discount`) | `form.receipt.*` |
| `field.checkbox.receipt.default_label`, `field.radio.receipt.{true,false}_label` | `form.receipt.checkbox_label`, `form.receipt.radio_{yes,no}` |
| `field.choice.select_option` | `form.choice.select_option` |
| `export.yes`, `export.no` | `form.value.yes`, `form.value.no` |
| `validation.file.*`, `file_upload.*` | `upload.validation.*`, `upload.*` |
| `email.{summary_title,receipt_title,total,reference,yes,no}` | `mail.*` |
| `email.status.*`, `email.status_mail.*` | `commerce.payment_status.*`, `commerce.status_mail.*` |
| `email.pay_now`, `email.payment_status` | `commerce.mail.pay_now`, `commerce.mail.payment_status` |
| `export.payment_status` | `commerce.csv.payment_status` |
| `wizard.discount_code`, `wizard.discount_code_help`, `wizard.receipt.discount` | `commerce.discount_code.label`, `commerce.discount_code.help`, `commerce.receipt.discount` |
| `validation.discount_invalid`, `validation.discount_rate_limited` | `commerce.validation.*` |
| `payment.*`, `payment_fake.*`, `payment_retry.*` | `commerce.payment.*`, `commerce.payment_fake.*`, `commerce.payment_retry.*` |

58 keys that nothing used any more were removed (old form settings labels, `field.type.*`, `wizard.success.*`,
top-level `receipt.*`, `validation.{email_invalid,min_number,max_number,must_accept}`, …).

### Admin translation keys prefixed per context (FW-703g3a)

Every key in the `admin` translation domain now starts with its context:
`yiggle_form_wizard.{form,submission,commerce,mail,webhook,processing}.*`. Sulu form and list metadata keys
(`fw_form_details`, `fw_submissions_list`, …) did not change. Website keys (`yiggle_form_wizard` domain) are
unchanged until FW-703g3b. Hosts that override admin translations, or use these keys in their own admin
metadata or JS, must rename them:

| Old prefix (`yiggle_form_wizard.`) | New prefix (`yiggle_form_wizard.`) |
|---|---|
| `forms`, `navigation.forms`, `navigation.manage`, `tabs.*`, `choices.*` | `form.` + the same rest |
| `admin.field.*`, `admin.email.*`, `admin.condition.*`, `admin.mail_variables.*` | `form.field.*`, `form.email.*`, `form.condition.*`, `form.mail_variables.*` |
| `admin.choices.*` | `form.email.choices.*` |
| other `admin.*` form settings (title, steps, capacity, captcha, success texts, …) | `form.*` |
| `admin.{show_receipt,payment_mode,payment_provider.*,fixed_amount,currency}`, `admin.payment_{pending,failed}_*`, `admin.discount_codes_enabled*` | `commerce.*` |
| `discount_codes.*` | `commerce.discount_codes.*` |
| `submissions.*` | `submission.*` |
| `export.*` | `submission.export.*` |
| `admin.retention.*` | `submission.retention.*` |
| `admin.test_mail.*`, `admin.mail_preview.*` | `mail.test_mail.*`, `mail.preview.*` |
| `admin.webhooks.*`, `webhook_attempts.*` | `webhook.settings.*`, `webhook.attempts.*` |
| `navigation.processing` | `processing.navigation` |
| `processing.*` | unchanged |

Hosts with a copied `file:` admin package (`assets/admin/node_modules/@yiggle/form-wizard-bundle`) must refresh
it (`npm install` or a sync) before rebuilding the Sulu admin.

### One Sulu `Admin` per context (FW-703g2)

- `Infrastructure\Sulu\Admin\FormWizardAdmin` is split into `Form\…\FormAdmin`, `Submission\…\SubmissionAdmin`,
  `Webhook\…\WebhookAdmin`, `Commerce\…\CommerceAdmin` (commerce on only) and `Processing\…\ProcessingAdmin`, each in
  `<Context>\Infrastructure\Sulu\Admin`. Navigation, views, tab order and permissions are unchanged; Sulu priorities
  (40 to 5) keep the order. `FormAdmin` owns the "Forms" menu item (`FormAdminKeys::NAVIGATION_ITEM`) and the
  `yiggle_form_wizard` admin config. Hosts that decorated or replaced `FormWizardAdmin` must target the new class.
- View, navigation and metadata keys moved to `Form\Application\Admin\FormAdminKeys`,
  `Commerce\Application\Admin\CommerceAdminKeys` and `ProcessingAdminKeys::VIEW` / `OVERVIEW_VIEW_TYPE`.
  `FormWizardKeys` is removed (see Moved classes); its `*DISCOUNT*` constants live in `CommerceAdminKeys`.

### Extensible form and submission entities (FW-703f)

- New `BaseWizardForm` / `BaseWizardSubmission` mapped superclasses; `WizardForm` / `WizardSubmission` stay the
  default entities on the same tables. Default configuration: no change, no migration.
- New config `yiggle_form_wizard.objects.{form,submission}.model|repository` and parameters
  `yiggle_form_wizard.model.{form,submission}.class`. A model must extend the base class.
- Create roots through `WizardFormFactoryInterface` / `WizardSubmissionFactoryInterface` instead of `new
  WizardForm()` / `new WizardSubmission()`; type-hint the interfaces, query by interface class.
- Own admin settings fields: a host `fw_form_details.xml` merged by Sulu plus a `WizardFormAdminSectionInterface`
  service. See `docs/extension-points.md` ("Own data on forms and submissions").

### `Mail` context (FW-703e1)

"Notification" left the class names. Database tables do not change (`fw_sent_notifications` keeps its name), and the
`yiggle_form_wizard.notifiers.email.*` configuration keys stay.

| Before | Now |
| --- | --- |
| `Domain\Entity\SentNotification` | `Mail\Domain\Model\SentMail` |
| `Domain\Notification\LifecycleMailTypeInterface`, `MailBranding`, `StatusMail` | `Form\Domain\Mail\…` (form settings) |
| `Application\Mail\MailTemplateRegistry` | `Form\Application\Mail\MailTemplateRegistry` |
| `Commerce\Domain\Notification\StatusMailType` | `Commerce\Domain\Mail\StatusMailType` |
| `Application\Mail\LifecycleMailTypeProviderInterface`, `LifecycleMailTypeRegistry` | `Mail\Application\Type\…` |
| `Application\Mail\MailBrandingResolver`, `ResolvedMailBranding` | `Mail\Application\Branding\…` |
| `Application\Mail\MailTemplateRenderer` | `Mail\Application\Template\MailTemplateRenderer` |
| `Application\Mail\SampleSubmissionFactory` | `Mail\Application\Preview\SampleSubmissionFactory` |
| `Message\SendStatusMail` | `Mail\Application\Message\SendStatusMail` (old name kept as `class_alias` until 0.8) |
| `Application\MessageHandler\SendStatusMailHandler` | `Mail\Application\MessageHandler\SendStatusMailHandler` |
| `Application\Service\ConfirmationResender`, `ConfirmationResult` | `Mail\Application\Confirmation\…` |
| `Application\Contract\AdminMailRecipientInterface`, `CustomerMailerInterface`, `MailContextProviderInterface`, `MailLogoUrlResolverInterface`, `StatusMailerInterface` | `Mail\Application\Port\…` |
| `Application\Contract\NotificationLogInterface` | `Mail\Application\Port\SentMailLogInterface` |
| `Application\Contract\NotificationDispatcherInterface::dispatchNotifications()` | `Mail\Application\Port\SubmissionMailerInterface::sendSubmissionMails()` |
| `Domain\Contract\WizardNotifierInterface`, `Application\Service\NotificationService`, tag `yiggle_form_wizard.wizard_notifier` | removed: listen to `WizardSubmissionCompletedEvent` or add a webhook instead |
| `Infrastructure\Notification\EmailNotifier` | `Mail\Infrastructure\Symfony\SubmissionMailer` (inject `SubmissionMailerInterface`) |
| `Infrastructure\Persistence\Doctrine\Notification\DoctrineNotificationLog` | `Mail\Infrastructure\Doctrine\DoctrineSentMailLog` |
| `Infrastructure\Sulu\Mail\SuluAdminMailRecipient`, `SuluMailLogoUrlResolver` | `Mail\Infrastructure\Sulu\…` |
| `Infrastructure\Sulu\Admin\Metadata\MailConditionMetadataVisitor`, `MailTemplateMetadataVisitor` | `Form\Infrastructure\Sulu\Metadata\…` |
| `Infrastructure\Sulu\Admin\Provider\EmailFieldProvider` | `Form\Infrastructure\Sulu\Admin\EmailFieldProvider` |
| `Infrastructure\Sulu\Admin\Controller\WizardTestMailController` | `Mail\UserInterface\Controller\Admin\WizardTestMailController` |
| `WizardSubmissionRepository::sentNotificationCountsSince()` | `sentMailCountsSince()` |

Messenger routing must use `Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail`. `debug:form-wizard`
no longer lists notifiers.

### `Webhook` context (FW-703e2)

The webhook settings of a form move to `Form` (the form owns them); delivery, payload and the attempt log move to
`Webhook`. Tables and the `yiggle_form_wizard.webhook_submission_fields` tag do not change.

| Before | Now |
| --- | --- |
| `Domain\Model\Webhook\Webhook`, `WebhookEvent`, `Application\Webhook\WebhookUrlPolicy` | `Form\Domain\Webhook\…` (form settings) |
| `Domain\Entity\WebhookAttempt` | `Webhook\Domain\Model\WebhookAttempt` |
| `Infrastructure\Persistence\Doctrine\Repository\WebhookAttemptRepository` | `Webhook\Infrastructure\Doctrine\WebhookAttemptRepository` (`@internal`, inject `Webhook\Domain\Repository\WebhookAttemptRepositoryInterface`) |
| `Message\SendWebhook` | `Webhook\Application\Message\SendWebhook` (old name kept as `class_alias` until 0.8) |
| `Infrastructure\Webhook\SendWebhookHandler` | `Webhook\Application\MessageHandler\SendWebhookHandler` |
| `Application\Webhook\WebhookPayloadBuilder`, `WebhookSubmissionFieldsInterface` | `Webhook\Application\Payload\…` |
| `Application\Webhook\WebhookTrigger` | `Webhook\Application\EventListener\WebhookTrigger` |
| `Infrastructure\Sulu\Admin\Controller\WebhookAttemptAdminController` | `Webhook\UserInterface\Controller\Admin\WebhookAttemptAdminController` |

The Doctrine mapping `YiggleFormWizardBundle` (alias `YiggleFormWizard`, `src/Domain/Entity`) is gone; every entity is
mapped per context. Messenger routing must use `Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook`.

### `Upload` context (FW-703e3a)

Storage, finalising and download URLs move to `Upload`. `Submission` may use `Upload`; `Upload` never uses
`Submission` (ADR 013 §3). Storage paths, the session key and the admin download route do not change.

| Before | Now |
| --- | --- |
| `Domain\Model\File\FileReference` | `Upload\Domain\Model\FileReference` |
| `Domain\Model\File\FileKind` | `Form\Domain\Model\FileKind` (field setting) |
| `Application\Contract\WizardFileStorageInterface` | `Upload\Application\Storage\WizardFileStorageInterface` |
| `Application\Upload\UploadFinalizer` | `Upload\Application\Storage\UploadFinalizer` |
| `Application\Contract\FileDownloadUrlGeneratorInterface` | `Upload\Application\Download\FileDownloadUrlGeneratorInterface` |
| `Application\Contract\MediaUrlResolverInterface` | `Form\Application\Media\MediaUrlResolverInterface` |
| `Infrastructure\Storage\FlysystemWizardFileStorage` | `Upload\Infrastructure\Flysystem\FlysystemWizardFileStorage` |
| `Infrastructure\Sulu\Upload\SuluFileDownloadUrlGenerator` | `Upload\Infrastructure\Sulu\SuluFileDownloadUrlGenerator` |
| `Infrastructure\Console\PurgeUploadsCommand` | `Upload\UserInterface\Command\PurgeUploadsCommand` |
| `Presentation\Web\Upload\UploadSessionRegistry` | `Upload\Application\Storage\UploadOwnershipInterface`, implemented by `Upload\Infrastructure\Session\SessionUploadOwnership` |
| `Infrastructure\Sulu\Admin\Controller\SubmissionFileDownloadController` | `Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController` |

### Step, field and step field interfaces removed (FW-703c2)

Step, field and step field are plain entities of the form aggregate (ADR 013 §5); type-hint the classes instead.

| Removed | Use |
| --- | --- |
| `Domain\Contract\Model\WizardStepInterface`, `WizardFieldInterface`, `WizardStepFieldInterface` | `Form\Domain\Model\WizardStep`, `WizardField`, `WizardStepField` |
| `Domain\Contract\Factory\WizardStepFactoryInterface`, `WizardFieldFactoryInterface`, `WizardStepFieldFactoryInterface` and `Infrastructure\Factory\WizardStepFactory`, `WizardFieldFactory`, `WizardStepFieldFactory` (and their service aliases) | `new WizardStep($uuid)`, `new WizardField($uuid)`, `new WizardStepField($step, $field, $uuid)` |

### No HTTP in the submission application layer (FW-703d3b)

Application services no longer read the request or the session; the website flow passes plain values instead.

| Before | Now |
| --- | --- |
| `Submission\Application\Security\ReturnUrlService` | `Submission\Infrastructure\Security\ReturnUrlService` (inject `ReturnUrlServiceInterface`) |
| `ReturnUrlServiceInterface::resolveReturnTo(Request $request)` | `resolveReturnTo(string $host, ?string ...$candidates)`: the first safe candidate, e.g. the stored URL, then `return_to` or the referer |
| `isValidSignedReturnUrl(string $signedUrl, Request $request)`, `isSameHostAbsoluteUrl(string $url, Request $request)` | `isValidSignedReturnUrl(string $uri, string $host)`, `isSameHostAbsoluteUrl(string $url, string $host)` |
| `Submission\Application\Completion\WizardCompletionState` | `Submission\Application\Completion\WizardCompletionStateInterface`, stored in the session by `Submission\Infrastructure\Session\SessionWizardCompletionState` |
| `WizardSubmissionCreatorInterface::create()` reading the return URL from the request | `create(..., ?string $returnUrl = null)`, filled from `CompleteWizard::$returnUrl` |
| `HiddenFieldTypeHandler::fixedValue()` found by field type key | `Form\Domain\FieldType\FixedValueFieldTypeInterface`: every field type implementing it is enforced server-side |
| `WizardResourceLoader::RESOURCE_LOADER_KEY` | `Form\Application\Content\FormContentKeys::RESOURCE_LOADER` (the old constant remains and points there) |

### Submission repository and admin ports (FW-703d3a)

`WizardSubmission` no longer names a `repositoryClass`. `EntityManager::getRepository(WizardSubmission::class)`
now returns Doctrine's default repository; inject one of the interfaces below instead.

| Before | Now |
| --- | --- |
| `Submission\Infrastructure\Doctrine\WizardSubmissionRepository` (persistence) | `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` (now also has `remove()`) |
| `WizardSubmissionRepository::findPageForForm()`, `notificationsFor()`, `sentAt()` | `Submission\Application\Admin\SubmissionAdminQueryInterface` |
| `WizardSubmissionRepository::iterateForExport()` | `Submission\Application\Export\SubmissionExportSourceInterface` |
| `Submission\Infrastructure\Doctrine\SubmissionListFilter` | `Submission\Application\Admin\SubmissionListFilter` |
| `Submission\Infrastructure\Sulu\Admin\SubmissionDetailBuilder` | `Submission\Application\Admin\SubmissionDetailBuilder` |
| `Submission\Infrastructure\Sulu\Admin\ExportFilterFactory` | `Submission\Application\Export\ExportFilterFactory` |
| `XlsxWriter::isSupported()` / `new XlsxWriter()` in callers | `Submission\Application\Export\SpreadsheetExportWriterInterface` |
| `ConditionFieldMetadataFactory::fieldTypes()` | `Form\Application\Condition\ConditionFieldTypes::all()` |
| `FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT`, `RESOURCE_KEY_SUBMISSIONS`, `LIST_KEY_SUBMISSIONS` | `Submission\Application\Admin\SubmissionAdminKeys` |

### Single-implementation submission interfaces removed, completion as a message (FW-703d2)

Interfaces without a second implementation, host extension point or test seam are removed (ADR 013 §4); type-hint
the classes instead. `WizardSubmissionInterface` and `WizardSubmissionFactoryInterface` stay: they are the
contracts for an extensible submission entity (ADR 013 §5).

| Removed | Use |
| --- | --- |
| `Submission\Application\FieldValue\FieldValueMapperInterface` | `Submission\Application\FieldValue\FieldValueMapper` |
| `Submission\UserInterface\WizardMount\WizardMountResolverInterface` (and its service alias) | `Submission\UserInterface\WizardMount\HybridWizardMountResolver` |
| `Submission\Application\Completion\WizardCompletionInterface`, `WizardManager`, `CompleteWizard`, `CompleteWizardRequest` | dispatch `Submission\Application\Message\CompleteWizard` on the message bus; `Submission\Application\MessageHandler\CompleteWizardHandler` returns a `CompleteWizardResult` |

`CompleteWizard` must be handled synchronously: do not route it to an async transport (also not through a `'*'`
catch-all route).

### Form repository and field type keys (FW-703c3)

Only the form aggregate has a repository. Inject `Form\Domain\Repository\WizardFormRepositoryInterface`
(`findByUuid()`, `findByUuids()`, `findWithStructure()`, `findAll()`, `add()`, `save()`, `remove()`); the entities no
longer declare a `repositoryClass`, so `EntityManager::getRepository()` returns Doctrine's default repository for them.
The step, field and step field repositories are removed: load them through their form.

Code outside the handlers recognises a bundled field type by `Form\Domain\FieldType\CoreFieldType::*` instead of the
handler's `KEY`. `FileUploadFieldTypeHandler::ADMIN_MAIL_LINK`, `ADMIN_MAIL_ATTACHMENT` and `sendsAttachments()` are
replaced by `Form\Domain\FieldType\FileUploadAdminMail` (`fromConfig($config)`).

### Field types and payment providers

The key now lives on the attribute and is required. `getKey()` is removed from `WizardFieldTypeHandlerInterface`,
`getAlias()` from `PaymentProviderInterface`. Handlers and providers are created on first use instead of all at
once, and two services with the same key fail the container build instead of one silently replacing the other.

```php
// before
#[AsWizardFieldType]
final class RatingFieldTypeHandler implements WizardFieldTypeHandlerInterface
{
    public function getKey(): string
    {
        return 'rating';
    }
}

// after
#[AsWizardFieldType('rating')]
final class RatingFieldTypeHandler implements WizardFieldTypeHandlerInterface
{
}
```

Payment providers: `#[AsPaymentProvider('acme')]` and remove `getAlias()`. A provider registered in service
configuration needs the tag `yiggle_form_wizard.payment_provider` with an `alias` attribute; a field type handler
needs `yiggle_form_wizard.field_type_handler` with a `key` attribute. `WizardFieldTypeRegistry` and
`PaymentProviderRegistry` take a service locator instead of an iterable.

### Removed

- `Application\Contract\EventBusInterface` and `Infrastructure\Symfony\SymfonyEventBus`: inject
  `Symfony\Contracts\EventDispatcher\EventDispatcherInterface`.
- The bundle requires `symfony/clock`; services read the time from `Psr\Clock\ClockInterface`, so tests can pass a
  `MockClock`.

### Submission read hooks (FW-703b2d2a)

Core reads payment data only through tagged hooks; Commerce implements each of them.

| Hook | Commerce implementation |
| --- | --- |
| `Application\Export\SubmissionExportColumnsInterface` | `PaymentStatusExportColumns` (payment status column) |
| `Webhook\Application\Payload\WebhookSubmissionFieldsInterface` | `PaymentStatusWebhookFields` (`submission.paymentStatus`) |
| `Infrastructure\Sulu\Admin\Service\SubmissionDetailContributorInterface` | `PaymentSubmissionDetailContributor` (overview status, payment timeline) |
| `Application\Monitoring\ProcessingSignalProviderInterface` | `OpenPaymentsSignalProvider` (`open_payments` signal) |
| `Application\Contract\MailContextProviderInterface` | `PaymentMailContextProvider` (`paymentUrl`, `paymentStatus`, `payment_status`) |

- The `$payments` and `$retryUrls` constructor arguments of `SubmissionCsvExporter`, `WebhookPayloadBuilder`,
  `SubmissionDetailBuilder`, `ProcessingOverviewBuilder` and `EmailNotifier` are replaced by an iterable of the hook.
- `ProcessingSnapshot::$openPayments` and `ProcessingHealth::OPEN_PAYMENTS`, `OPEN_PAYMENT_AFTER_MINUTES` and
  `OPEN_PAYMENT_WINDOW_DAYS` move to `Commerce\Application\Monitoring\OpenPaymentsSignalProvider`.
- With commerce disabled, webhook payloads and the admin submission detail no longer contain `paymentStatus: null`;
  the key is absent. Mail templates no longer receive `paymentUrl` and `paymentStatus`: use `|default(null)` in
  template overrides.

### Payments leave the submission (FW-703b2b)

The upgrade migration (step 4) adds `fw_submission.hold_started_at` and fills it with the latest payment start of
each submission. `fw_submission_payment` itself is unchanged.

- `WizardSubmissionInterface::getPayments()`, `getLatestPayment()` and `addPayment()` are removed. Use
  `Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface` (`paymentsOf()`, `latestOf()`, `add()`).
- `WizardSubmissionRepositoryInterface::findPaymentByProviderReference()` moves to that repository as
  `findByProviderReference()`; `WizardSubmissionRepository::countOpenPayments()` becomes `countOpen()` there.
- Capacity: an awaiting submission holds its place from `getHoldStartedAt()` (set through `startHold()` when a
  payment attempt starts), or from its creation. Counting is unchanged.
- `LifecycleMailTypeInterface::appliesToSubmission()` moves to the provider:
  `LifecycleMailTypeProviderInterface::appliesToSubmission($type, $submission)`; the registry asks the provider that
  registered the type. `StatusMailType::appliesToSubmission()` is removed, `appliesTo(PaymentStatus)` stays.
- `yiggle:form-wizard:personal-data` gets extra columns and JSON keys from
  `Application\Privacy\PersonalDataSectionInterface` (tagged `yiggle_form_wizard.personal_data_section`); Commerce
  adds `payments`, so the output is unchanged.

### Payment settings leave the form (FW-703b2a)

The upgrade migration (step 4) creates `fw_form_payment_settings` (one row per form, primary key `form_uuid`),
copies the payment columns of `fw_forms` and drops them there.

- `WizardFormInterface::getPaymentSettings()` / `setPaymentSettings()` are removed. Read and store the settings
  through `Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface` (`settingsFor($form)`,
  `save($form, $settings)`); without a row the defaults (no payment) apply.
- Templates: replace `form_wizard_commerce_enabled() and wizard.paymentSettings.showReceipt` with
  `form_wizard_shows_receipt(wizard)`. Prices use `CommerceFeature::currency($form)`.
- The payment fields leave `WizardFormAggregateInput` and `WizardFormResource`. Other contexts add fields to the
  form admin API through `Infrastructure\Sulu\Admin\Service\WizardFormAdminSectionInterface` (tagged
  `yiggle_form_wizard.admin.form_section`); the JSON shape is unchanged.
- An invalid fixed amount in the admin now answers 422 instead of 500.
- `WizardDefinitionValidator` no longer reports a payment mode stored while commerce is disabled; it is ignored, as
  `CommerceFeature::collectsPayment()` already did.


## 0.7.0: commerce as an optional module (FW-702)

Prices, payments, discount codes and VAT moved into an optional commerce module (see
`docs/extension-points.md`, *Commerce module and completion gate*). It stays enabled by default in 0.7, so
existing sites keep working; the default becomes `false` in 1.0.

### Configuration

The root `payment` key moved under `commerce`. The old key still works in 0.7 but triggers a deprecation.

```yaml
# before
yiggle_form_wizard:
    payment:
        mollie: { api_key: '%env(MOLLIE_API_KEY)%' }

# after
yiggle_form_wizard:
    commerce:
        enabled: true   # set explicitly; the default flips to false in 1.0
        payment:
            mollie: { api_key: '%env(MOLLIE_API_KEY)%' }
```

Routes need no change: keep importing `@YiggleFormWizardBundle/config/routes/*.yaml`; the payment routes are only
registered when commerce is enabled.

### Moved classes

Update `use` statements and service ids of classes you reference, decorate or replace. Upgrading straight to the
final 0.7.0: these classes moved again into `Commerce\…`; see the FW-703 table above.

| Before | Now |
| --- | --- |
| `Application\Contract\DiscountCodeRepositoryInterface` | `Application\Commerce\Contract\DiscountCodeRepositoryInterface` |
| `Application\Contract\PaymentRetryUrlGeneratorInterface` | `Application\Commerce\Contract\PaymentRetryUrlGeneratorInterface` |
| `Application\Contract\WizardPaymentInitiatorInterface` | `Application\Commerce\Contract\WizardPaymentInitiatorInterface` |
| `Application\Service\DiscountResolver`, `DiscountUsageRecorder` | `Application\Commerce\Discount\…` |
| `Application\Service\PaymentInitiationFailed`, `PaymentProviderMismatch`, `PaymentStatusProcessor`, `WizardPaymentInitiator` | `Application\Commerce\Payment\…` |
| `Application\Payment\PaymentProviderRegistry`, `PaymentProviderRegistryInterface` | `Application\Commerce\Payment\…` |
| `Application\Service\PriceCalculator` | `Application\Commerce\Pricing\PriceCalculator` |
| `Application\Service\PriceCalculatorInterface` | `Application\Contract\PriceCalculatorInterface` (core; `NullPriceCalculator` without commerce) |
| `Infrastructure\Payment\Attribute\AsPaymentProvider` | `Infrastructure\Commerce\Payment\Attribute\AsPaymentProvider` |
| `Infrastructure\Payment\Fake\FakePaymentProvider` | `Infrastructure\Commerce\Payment\Fake\FakePaymentProvider` |
| `Infrastructure\Payment\Mollie\MollieClientFactory`, `Infrastructure\Payment\Provider\MollieProvider` | `Infrastructure\Commerce\Payment\Mollie\…` |
| `Infrastructure\Persistence\Doctrine\Repository\DiscountCodeRepository` | `Infrastructure\Commerce\Persistence\DiscountCodeRepository` |
| `Infrastructure\Sulu\Admin\Controller\DiscountCodeAdminController` | `Infrastructure\Commerce\Sulu\Controller\DiscountCodeAdminController` |
| `Infrastructure\Sulu\Admin\Provider\PaymentProviderValuesProvider` | `Infrastructure\Commerce\Sulu\Provider\PaymentProviderValuesProvider` |
| `Presentation\Web\Controller\FakePaymentController`, `PaymentRetryController`, `PaymentWebhookController`, `ReceiptPreviewController` | `Presentation\Web\Commerce\Controller\…` |
| `Presentation\Web\EventSubscriber\WizardReturnListener` | `Presentation\Web\Commerce\EventSubscriber\WizardReturnListener` |
| `Presentation\Web\Form\Discount\DiscountCodeField`, `Presentation\Web\Form\Receipt\ReceiptTriggerDecider` | `Presentation\Web\Commerce\Form\…` |
| `Presentation\Web\Security\PaymentRetryUrlGenerator` | `Presentation\Web\Commerce\Security\PaymentRetryUrlGenerator` |

All namespaces are below `Yiggle\FormWizardBundle\`. Custom payment providers only need the new `AsPaymentProvider`
import.

### Changed API

- `WizardSubmissionCreatorInterface::create()` returns `['submission' => …, 'held' => bool]` instead of
  `noPaymentRequired`; `held` is the inverse (true when the completion gate holds the submission for payment).
- New `Application\Contract\CompletionGateInterface` decides whether a submission completes directly or waits; see
  `docs/extension-points.md`.
- Status mails are registered through `Application\Mail\LifecycleMailTypeProviderInterface`; stored `statusMails`
  configuration keeps working.

### Templates

Overrides that show prices or a receipt should check `form_wizard_commerce_enabled()`, as the bundle's
`submission/wizard/variants/card.html.twig` now does. Rebuild the Sulu admin after updating.


## 0.7.0: submission lifecycle and payment attempts (FW-701)

A submission no longer carries a payment status. `WizardSubmission::getStatus()` returns a
`Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus`, and each payment attempt is a
`Yiggle\FormWizardBundle\Domain\Entity\SubmissionPayment` with its own `PaymentStatus` (see
`docs/payment-lifecycle.md`).

### Database

The data moves in the upgrade migration (step 4 of the 0.7.0 upgrade steps). For payments it:

- creates `fw_submission_payment` and adds `completed_at` and `return_url` to `fw_submission`;
- copies one payment row per submission with a payment reference (reference, provider, amount, currency, old
  status, payment started and paid timestamps);
- maps the status: `completed`, `refunded` → `completed` (the payment row keeps `refunded`); `open`, `pending` →
  `awaiting_payment` with an amount, otherwise `submitted`; `failed`, `expired` → `awaiting_payment`;
  `cancelled` → `cancelled`;
- drops `payment_reference`, `provider`, `return_url_signed`, `payment_started_at` and `paid_at`.

Old columns a host never created are skipped. The migration cannot be rolled back; restore the backup instead.

### Removed and changed API

| Before | Now |
| --- | --- |
| `getStatus(): PaymentStatus` | `getStatus(): SubmissionStatus`, `getCompletedAt()` |
| `getPaymentReference()`, `getProvider()` | `getLatestPayment()?->getProviderReference()`, `->getProvider()` |
| `getPaymentStartedAt()`, `getPaidAt()` | `getLatestPayment()?->getStartedAt()`, `->getPaidAt()`, `->getRefundedAt()` |
| `getReturnUrlSigned()` | `getReturnUrl()` (the page the form was submitted from) |
| `PaymentProviderInterface::startPayment(WizardSubmissionInterface)` | `startPayment(SubmissionPayment $payment)`; store the transaction id with `$payment->setProviderReference()` |
| `WizardSubmissionRepositoryInterface::findOneByPaymentReference()` | `findPaymentByProviderReference(): ?SubmissionPayment` |
| `WizardPaymentInitiatedEvent($form, $submission, $paymentUrl)` | adds `$payment` |
| `WizardPaymentFailedEvent($wizard, $submission, $error)` | adds `?SubmissionPayment $payment`; dispatched by the initiator |
| `StatusMailType::appliesTo(PaymentStatus)` | still per payment status; `PaymentMailTypes::appliesToSubmission()` checks the submission and its latest attempt (since FW-703b2b) |

Also changed:

- The status filters (submission list, export, `WizardFormProviderInterface`) take `SubmissionStatus` values:
  `submitted`, `awaiting_payment`, `completed`, `cancelled`.
- Twig: `submission.status.value` is a submission status; the `paymentStatus` mail variable is the latest
  attempt's status. A retry template override that checks `'refunded'` can drop that check.
- Webhook payloads add `paymentStatus` next to `status` (now the submission status).
- A failed attempt keeps the submission `awaiting_payment`, so the place stays reserved until the reservation window
  of its latest attempt ends.
- Rebuild the Sulu admin after updating (the submission detail shows the payment status).

The form settings moved out of `WizardForm` into four immutable Doctrine embeddables in
`Yiggle\FormWizardBundle\Domain\Model\Form`. The column names are unchanged, so **no migration is needed**.

`WizardFormInterface` drops the separate getters and setters. Read a setting through the embeddable that owns it,
and change it by passing a new instance built with its `with…()` methods:

```php
// before
$form->getSubject();
$form->setMaxRegistrations(50);

// after
$form->getMailSettings()->getSubject();
$form->setAvailabilitySettings($form->getAvailabilitySettings()->withMaxRegistrations(50));
```

The getter names on the embeddables are the same as the old ones on the form. Each `setX()` became `withX()`.

| Embeddable (`getX()` / `setX()` on the form) | Moved getters and setters |
|---|---|
| `MailSettings` (`getMailSettings()`) | `getSubject`, `getCustomerSubject`, `getFromEmail`, `getFromName`, `getMailTextAdmin`, `getMailTextCustomer`, `getCustomerTextBlocks`, `getReceivers`, `getCustomerEmailToField`, `isDisableAdminMails`, `isDisableCustomerMails`, `isIncludeFormCopyInAdminMail`, `isIncludeFormCopyInCustomerMail`, `isIncludeReceiptInAdminMail`, `isIncludeReceiptInCustomerMail`, `getStatusMail`, `getMailBranding` |
| `PaymentSettings` (`getPaymentSettings()`) | `getPaymentMode`, `getPaymentProvider`, `getCurrency`, `getFixedAmount`, `isDiscountCodesEnabled`, `getShowReceipt` |
| `AvailabilitySettings` (`getAvailabilitySettings()`) | `getMaxRegistrations`, `getOpenUntil`, `getClosedMessage` |
| `CompletionMessages` (`getCompletionMessages()`) | `getSubmitLabel`, `getSuccessTitle`, `getSuccessText`, `getSuccessLink`, `getPaymentPendingTitle`, `getPaymentPendingText`, `getPaymentFailedTitle`, `getPaymentFailedText` |

Validation is stricter: `PaymentSettings` rejects a currency that is not three upper-case letters and
`AvailabilitySettings` rejects a capacity below 1 (use `null` for no limit). Both throw `\InvalidArgumentException`.

**Overridden templates.** Twig reads the same values through the embeddable, for example
`wizard.successTitle` becomes `wizard.completionMessages.successTitle`, `wizard.closedMessage` becomes
`wizard.availabilitySettings.closedMessage`, `wizard.getShowReceipt()` becomes `wizard.paymentSettings.showReceipt`
and `wizard.fromName` becomes `wizard.mailSettings.fromName`. Check your overrides in
`templates/bundles/YiggleFormWizardBundle/`.

**Custom Doctrine mapping.** If your app configures the bundle's mapping itself instead of relying on the prepended
config, also map `src/Domain/Model/Form` with prefix `Yiggle\FormWizardBundle\Domain\Model\Form`.

## Unreleased: roadmap phases 4 to 6

### Database

These columns and tables are part of the bundle's upgrade migration (0.7.0 upgrade steps, step 4); do not
generate a host migration for them. For reference, it adds:

| Table | Change |
|-------|--------|
| `fw_forms` | `captchaEnabled` boolean, default false |
| `fw_forms` | `retentionMonths` integer, nullable (existing forms: null = site default; new forms: 12) |
| `fw_forms` | `discountCodesEnabled` boolean, default false |
| `fw_forms` | `maxRegistrations` integer, `openUntil` datetime_immutable, `closedMessage` text, all nullable |
| `fw_forms` | `currency` string(3), default 'EUR' |
| `fw_forms` | `webhooks` json, nullable |
| `fw_submission` | `paymentStartedAt`, `paidAt`, `handledAt` datetime_immutable and `internalNote` text, all nullable |
| new | `fw_discount_codes` |
| new | `fw_webhook_attempts` |

The column names above are the old camelCase property names; since 0.7.0 every column has an explicit
snake_case name. Then rebuild the Sulu admin
(`bin/adminconsole sulu:admin:update-build`).

### Configuration

- `payment.mollie.enabled` now defaults to "enabled when `api_key` is set". `enabled: true` without an
  `api_key` is a configuration error; set the key or `enabled: false`.
- Starting a Mollie payment on `localhost` without `payment.mollie.webhook_url_base` throws a
  `LogicException` instead of returning no payment URL. Use the `fake` provider locally (on by default in
  debug mode; `payment.fake.enabled: false` hides it).
  Without `--older-than` it applies each form's own retention period; `--form` now requires `--older-than`.
- Route the new message `Yiggle\FormWizardBundle\Message\SendWebhook` to an asynchronous transport.

### Contracts

Custom implementations of these interfaces must add the new methods (the bundle's entities and models
already do):

- `WizardFormInterface`: `isCaptchaEnabled()`, `getRetentionMonths()`, `isDiscountCodesEnabled()`,
  `getMaxRegistrations()`, `getOpenUntil()`, `getClosedMessage()`, `getCurrency()`, `getWebhooks()` and
  their setters; constant `RETENTION_CHOICES`.
- `WizardSubmissionInterface`: `getPaymentStartedAt()`, `getPaidAt()`, `getHandledAt()`,
  `getInternalNote()` and their setters.
- `WizardReceiptInterface`: `getCurrency()`, `hasVat()`, `getVatBreakdown()`, `getVatCents()`,
  `getSubtotalCents()`.

### Behaviour

- `FieldValueMapperInterface::map()` returns a `Symfony\Component\Translation\TranslatableMessage` for
  yes/no answers instead of the string `__trans__:export.yes`. Translate it with
  `$value->trans($translator)`.
- `WizardRuntime::run()` takes the currency from the form; its third argument is an optional override.
  The `/_wizard/{id}` route no longer has a `currency` default.
- `WizardPaymentInitiator::startPayment()` marks the submission `pending` (and reserves its place) before
  calling the provider, and `failed` when the provider throws.
- The quantity-with-price description no longer contains a currency sign (`3 × 15,00`).
- `VisibilityMap::filter()` keeps keys that start with `fw:` (system values such as the discount).
- The submissions permission `yiggle.dynamic_form_wizard_submissions` gained `DELETE`; grant it to roles
  that may delete submissions.

### Templates

If you override these templates, compare them with the new versions:

- `submission/wizard/_actions.html.twig` needs `wizard` (for the captcha) and renders the "Finish" hint on
  "Next"; the variants pass `wizard` to it.
- `submission/wizard/variants/*.html.twig` pass `formAction` to `form_start` when it is set.
- `submission/wizard/_widget.html.twig` and `_widget_inner.html.twig` pass `completionStatus`,
  `retryToken`, `unavailable` and `formAction`; `_widget_inner` renders `_unavailable.html.twig` for
  closed or full forms.
- `commerce/wizard/_receipt.html.twig` and the mail templates show the VAT breakdown and use
  `receipt.currency` instead of `EUR`.

## Unreleased: framework-agnostic templates

- Templates render `yw-*` hook classes plus `yiggle_form_wizard.theme.classes`. If you copied templates only to change classes, delete the overrides and configure the classes instead (see `docs/extension-points.md`).
- The step title is an `h2` by default; set `theme.heading_level: 1` for the old `h1`.
- `_receipt_mobile_body.html.twig` and `_content.html.twig` were removed. Overrides that include `_receipt_mobile_body` keep working only if you also override that file.
- Every field now renders an empty `.yw-errors#{id}_errors` container; CSS that styles `.yw-errors` should hide it when empty (`.yw-errors:empty { display: none }`).
- Mail colors moved to `yiggle_form_wizard.mail.theme`; set it to keep your own palette.

## Unreleased: server-side condition enforcement

- Configured conditions now affect validation, stored submissions, pricing, mail and exports.
  Hidden fields do not validate, their answers are removed at completion, and they contribute
  no field or base prices. The wizard-level fixed amount remains unconditional.
- Hidden customer-email fields are not eligible recipient addresses. CSV columns remain
  present with empty hidden cells. Exports and notifications of historical submissions apply
  the current wizard rules, without rewriting historical data.
- Receipt previews replace the submitted step's answers, so omitted checkboxes no longer
  retain saved checked values. Unvisited steps remain available during flow navigation.
- No additional schema migration is required beyond the earlier nullable condition columns.
  Forms without conditions keep their existing behavior. Browser updates and navigation
  step skipping are separate tickets.

## Unreleased: condition evaluation foundation

- Generate a host Doctrine migration adding nullable JSON `conditions` columns to
  `fw_steps` and `fw_step_fields`. Keep existing rows null for unconditional visibility.
  The bundle does not ship migrations.
- Custom `WizardStepInterface` and `WizardStepFieldInterface` implementations must add
  `getConditions(): ?ConditionSet` and `setConditions(?ConditionSet): self`, using
  `Domain\Model\Condition\ConditionSet`. The built-in entities handle JSON conversion.
- Direct `WizardFieldTypeHandlerInterface` implementations must provide
  `getSupportedConditionOperators(): array` returning a list of `ConditionOperator` cases.
  Implementations extending `AbstractWizardFieldTypeHandler` inherit text-oriented defaults.
- Use `Domain\Contract\ConditionEvaluatorInterface` for custom condition consumers.
  References use step UUIDs and field names, and missing/hidden/later sources fail closed.
  This release does not yet enable condition enforcement in public forms, pricing or notifications.

## Unreleased: remaining hardening

- Generate a host Doctrine migration adding the non-null boolean `published` property to
  the wizard-form table with a database default of true. Backfill existing rows as true.
  The bundle ships no migrations. The **Published** admin setting now gates public forms,
  submissions and receipt previews, including runtime use by embedded forms.
- Custom `WizardFormInterface` implementations must add `isPublished(): bool` and
  `setPublished(bool): self`, with existing forms remaining published after upgrade.
- Payment return URLs now expire 24 hours after signing. Previously issued signatures
  without expiration are ignored. Provider webhooks continue to synchronize payment status.
  Custom signers must include Symfony UriSigner's `_expiration` parameter in the signature.
- Run Composer to install the new direct `symfony/html-sanitizer` and `twig/intl-extra`
  dependencies. The latter supplies the currency filter already used by receipt templates.
- Editor HTML is sanitized at rendering. Unsafe markup and attributes, including scripts,
  embedded content and event handlers, no longer render. Custom templates should use
  `sanitize_html('yiggle_form_wizard.admin_html')` rather than applying `raw` to stored HTML.
  Review the host's trusted hosts, rate limits and editor permissions as described in README.

## Unreleased: webhook robustness

- Handle the new `PaymentStatus::Refunded` enum case in custom exhaustive matches and
  integrations. Existing string status columns already support its value; no schema
  migration is required.
- `PaymentStatus::canTransitionTo()` protects completed and refunded payments. Custom
  providers should return `Refunded` only for an explicit full refund; partial refunds
  remain `Completed`. Provider lookup errors must throw instead of returning `Failed`.
- Webhooks now return an empty HTTP 200 body for both known and unknown transaction
  references. Update clients that expected `OK` or an HTTP 404 for an unknown reference.
  A mismatched provider still returns HTTP 404, and processing errors return HTTP 500.

## Unreleased: payment return status

- Generate a Doctrine migration in the host application for four nullable wizard-form
  properties: `paymentPendingTitle` and `paymentFailedTitle` (string, length 255),
  `paymentPendingText` and `paymentFailedText` (text). Column names follow the host's
  Doctrine naming strategy. The bundle does not ship migration classes.
- Custom `WizardFormInterface` implementations must implement getters and setters for
  these four properties.
- Update custom `ReturnUrlServiceInterface` implementations: the second argument of
  `buildSignedFinalUrl()` is now `string $submissionUuid`, replacing `$status`.
  Sign `fw_submission` rather than `fw_status` and pass the submission UUID from custom
  payment providers. The default Mollie provider already does this.
- Status-only payment return URLs issued before this upgrade are ignored. They cannot
  display a success screen. Webhooks continue to update their submissions.
