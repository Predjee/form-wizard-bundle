<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Resource;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Support\PHPStan\Types;

/**
 * @phpstan-import-type SuccessLink from Types
 */
final readonly class WizardFormResource
{
    /**
     * @param SuccessLink|null $successLink
     * @param array<int, array{email: string, name: string|null, receiverType: string, type: string, conditions: array<string, mixed>|null}> $receivers
     * @param array<int, WizardStepResource> $steps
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
        public string $currency,
        public ?string $openUntil,
        public ?string $closedMessage,
        public ?int $maxRegistrations,
        public bool $discountCodesEnabled,
        public string $retentionMonths,
        public bool $captchaEnabled,
        public bool $showSummary,
        public bool $showReceipt,
        public string $paymentMode,
        public ?string $paymentProvider,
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
        public bool $failedMailEnabled,
        public ?string $failedMailSubject,
        public ?string $paymentFailedText,
        public bool $reminderMailEnabled,
        public int $reminderMailAfterHours,
        public ?string $reminderMailSubject,
        public ?string $reminderMailText,
        public ?string $customerEmailToField,
        public array $receivers,
        public array $steps,
        public ?string $fixedAmount,
        public ?string $paymentPendingTitle,
        public ?string $paymentPendingText,
        public ?string $paymentFailedTitle,
        public ?string $failedMailText,
        public ?string $renderVariant
    ) {
    }

    public static function fromEntity(WizardFormInterface $form): self
    {
        $failed = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentFailed);
        $branding = $form->getMailSettings()->getMailBranding();
        $reminder = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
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
            currency: $form->getPaymentSettings()->getCurrency(),
            openUntil: $form->getAvailabilitySettings()->getOpenUntil()?->format('Y-m-d\\TH:i:s'),
            closedMessage: $form->getAvailabilitySettings()->getClosedMessage(),
            maxRegistrations: $form->getAvailabilitySettings()->getMaxRegistrations(),
            discountCodesEnabled: $form->getPaymentSettings()->isDiscountCodesEnabled(),
            retentionMonths: $form->getRetentionMonths() === null ? 'default' : (string) $form->getRetentionMonths(),
            captchaEnabled: $form->isCaptchaEnabled(),
            showSummary: $form->getShowSummary(),
            showReceipt: $form->getPaymentSettings()->getShowReceipt(),
            paymentMode: $form->getPaymentSettings()->getPaymentMode()->value,
            paymentProvider: $form->getPaymentSettings()->getPaymentProvider(),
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
            failedMailEnabled: $failed->enabled,
            failedMailSubject: $failed->subject,
            failedMailText: $failed->text,
            reminderMailEnabled: $reminder->enabled,
            reminderMailAfterHours: $reminder->afterHours,
            reminderMailSubject: $reminder->subject,
            reminderMailText: $reminder->text,
            customerEmailToField: $form->getMailSettings()->getCustomerEmailToField(),
            receivers: $receivers,
            steps: array_map(
                WizardStepResource::fromEntity(...),
                $form->getOrderedSteps()
            ),
            fixedAmount: $form->getPaymentSettings()->getFixedAmount(),
            renderVariant: $form->getRenderVariant()->value,
        );
    }
}
