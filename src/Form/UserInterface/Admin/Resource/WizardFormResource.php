<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormSettingsMapper;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;

/**
 * @phpstan-import-type SuccessLink from WizardFormAggregateInput
 *
 * @internal
 */
final readonly class WizardFormResource implements \JsonSerializable
{
    /**
     * @param SuccessLink|null $successLink
     * @param array<int, array{email: string, name: string|null, receiverType: string, type: string, conditions: array<string, mixed>|null}> $receivers
     * @param array<int, WizardStepResource> $steps
     * @param array<string, mixed> $sections values of the settings sections, see FormSettingsSectionInterface
     */
    public function __construct(
        public string $id,
        public string $title,
        public bool $enabled,
        public bool $published,
        /**
         * @var list<array{type: string, id: string, url: string, events: list<string>, secret: string}>
         */
        public array $webhooks,
        public ?string $openUntil,
        public ?string $closedMessage,
        public ?int $maxRegistrations,
        public string $retentionMonths,
        public bool $captchaEnabled,
        public string $locale,
        public bool $showSummary,
        public ?string $submitLabel,
        public ?string $successTitle,
        public ?string $successText,
        public ?array $successLink,
        public ?string $subject,
        public ?string $fromEmail,
        public ?string $fromName,
        public ?string $mailTextAdmin,
        public ?string $mailTextCustomer,
        public bool $disableAdminMails,
        public bool $disableCustomerMails,
        public bool $includeFormCopyInCustomerMail,
        public bool $includeReceiptInAdminMail,
        public bool $includeFormCopyInAdminMail,
        public ?string $customerSubject,
        /**
         * @var list<array{type: string, text: string, conditions: array<string, mixed>|null}>
         */
        public array $customerTextBlocks,
        public bool $includeReceiptInCustomerMail,
        public ?string $mailBrandColor,
        /**
         * @var array{id: int}|null
         */
        public ?array $mailLogo,
        public ?string $mailFooterText,
        public ?string $mailTemplate,
        public ?string $paymentFailedText,
        public ?string $customerEmailToField,
        public array $receivers,
        public array $steps,
        public ?string $paymentPendingTitle,
        public ?string $paymentPendingText,
        public ?string $paymentFailedTitle,
        public ?string $renderVariant,
        public int $revision = 1,
        private array $sections = [],
        public bool $limitRegistrations = false,
        public bool $closeOnDate = false,
        public bool $redirectAfterSending = false,
        public bool $sendAdminMails = true,
        public bool $sendCustomerMails = true,
    ) {
    }

    /**
     * @param array<string, mixed> $sections
     */
    public static function fromEntity(WizardFormInterface $form, array $sections = []): self
    {
        $branding = $form->getMailSettings()->getMailBranding();
        $switches = FormSettingsMapper::switches($form);
        /** @var array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}> $rawReceivers */
        $rawReceivers = $form->getMailSettings()->getReceivers();

        $receivers = array_values(array_map(
            /**
             * @param array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>} $r
             * @return array{type: string, email: string, name: string|null, receiverType: string, conditions: array<string, mixed>|null}
             */
            static function (array $r): array {
                $type = $r['type'];

                return [
                    'type' => $type,
                    'email' => $r['email'],
                    'name' => $r['name'] ?? null,
                    'receiverType' => (string) ($r['receiverType'] ?? $type),
                    'conditions' => $r['conditions'] ?? null,
                ];
            },
            $rawReceivers
        ));

        return new self(
            id: $form->getUuid(),
            title: $form->getTitle(),
            enabled: $form->isEnabled(),
            published: $form->isPublished(),
            webhooks: array_map(static fn (Webhook $webhook): array => [
                'type' => 'webhook',
                ...$webhook->toArray(),
            ], $form->getWebhooks()),
            openUntil: $form->getAvailabilitySettings()->getOpenUntil()?->format('Y-m-d\\TH:i:s'),
            closedMessage: $form->getAvailabilitySettings()->getClosedMessage(),
            maxRegistrations: $form->getAvailabilitySettings()->getMaxRegistrations(),
            retentionMonths: $form->getRetentionMonths() === null ? 'default' : (string) $form->getRetentionMonths(),
            captchaEnabled: $form->isCaptchaEnabled(),
            locale: $form->getLocale() ?? 'default',
            showSummary: $form->getShowSummary(),
            submitLabel: $form->getCompletionMessages()->getSubmitLabel(),
            paymentPendingTitle: $form->getCompletionMessages()->getPaymentPendingTitle(),
            paymentPendingText: $form->getCompletionMessages()->getPaymentPendingText(),
            paymentFailedTitle: $form->getCompletionMessages()->getPaymentFailedTitle(),
            paymentFailedText: $form->getCompletionMessages()->getPaymentFailedText(),
            successTitle: $form->getCompletionMessages()->getSuccessTitle(),
            successText: $form->getCompletionMessages()->getSuccessText(),
            successLink: $form->getCompletionMessages()->getSuccessLink(),
            subject: $form->getMailSettings()->getSubject(),
            fromEmail: $form->getMailSettings()->getFromEmail(),
            fromName: $form->getMailSettings()->getFromName(),
            mailTextAdmin: $form->getMailSettings()->getMailTextAdmin(),
            mailTextCustomer: $form->getMailSettings()->getMailTextCustomer(),
            disableAdminMails: $form->getMailSettings()->isDisableAdminMails(),
            disableCustomerMails: $form->getMailSettings()->isDisableCustomerMails(),
            includeFormCopyInCustomerMail: $form->getMailSettings()->isIncludeFormCopyInCustomerMail(),
            includeReceiptInAdminMail: $form->getMailSettings()->isIncludeReceiptInAdminMail(),
            includeFormCopyInAdminMail: $form->getMailSettings()->isIncludeFormCopyInAdminMail(),
            customerSubject: $form->getMailSettings()->getCustomerSubject(),
            customerTextBlocks: array_map(static fn (array $block): array => [
                'type' => 'text_block',
                'text' => $block['text'],
                'conditions' => $block['conditions'] ?? null,
            ], $form->getMailSettings()->getCustomerTextBlocks()),
            includeReceiptInCustomerMail: $form->getMailSettings()->isIncludeReceiptInCustomerMail(),
            mailBrandColor: $branding->brandColor,
            mailLogo: $branding->logoMediaId === null ? null : [
                'id' => $branding->logoMediaId,
            ],
            mailFooterText: $branding->footerText,
            mailTemplate: $branding->template,
            customerEmailToField: $form->getMailSettings()->getCustomerEmailToField(),
            receivers: $receivers,
            steps: array_map(
                WizardStepResource::fromEntity(...),
                $form->getOrderedSteps()
            ),
            renderVariant: $form->getRenderVariant()->value,
            revision: $form->getRevision(),
            sections: $sections,
            limitRegistrations: $switches['limitRegistrations'],
            closeOnDate: $switches['closeOnDate'],
            redirectAfterSending: $switches['redirectAfterSending'],
            sendAdminMails: $switches['sendAdminMails'],
            sendCustomerMails: $switches['sendCustomerMails'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        $fields = get_object_vars($this);
        unset($fields['sections']);

        return [...$fields, ...$this->sections];
    }
}
