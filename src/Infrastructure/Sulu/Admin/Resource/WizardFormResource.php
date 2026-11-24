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
        $failed = $form->getStatusMail(StatusMailType::PaymentFailed);
        $branding = $form->getMailBranding();
        $reminder = $form->getStatusMail(StatusMailType::PaymentReminder);
        /** @var array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}> $rawReceivers */
        $rawReceivers = $form->getReceivers();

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
            currency: $form->getCurrency(),
            openUntil: $form->getOpenUntil()?->format('Y-m-d\\TH:i:s'),
            closedMessage: $form->getClosedMessage(),
            maxRegistrations: $form->getMaxRegistrations(),
            discountCodesEnabled: $form->isDiscountCodesEnabled(),
            retentionMonths: $form->getRetentionMonths() === null ? 'default' : (string) $form->getRetentionMonths(),
            captchaEnabled: $form->isCaptchaEnabled(),
            showSummary: $form->getShowSummary(),
            showReceipt: $form->getShowReceipt(),
            paymentMode: $form->getPaymentMode()->value,
            paymentProvider: $form->getPaymentProvider(),
            submitLabel: $form->getSubmitLabel(),
            paymentPendingTitle: $form->getPaymentPendingTitle(),
            paymentPendingText: $form->getPaymentPendingText(),
            paymentFailedTitle: $form->getPaymentFailedTitle(),
            paymentFailedText: $form->getPaymentFailedText(),
            successTitle: $form->getSuccessTitle(),
            successText: $form->getSuccessText(),
            successLink: $form->getSuccessLink(),
            subject: $form->getSubject(),
            fromEmail: $form->getFromEmail(),
            fromName: $form->getFromName(),
            mailTextAdmin: $form->getMailTextAdmin(),
            mailTextCustomer: $form->getMailTextCustomer(),
            disableAdminMails: $form->isDisableAdminMails(),
            disableCustomerMails: $form->isDisableCustomerMails(),
            includeFormCopyInCustomerMail: $form->isIncludeFormCopyInCustomerMail(),
            includeReceiptInAdminMail: $form->isIncludeReceiptInAdminMail(),
            includeFormCopyInAdminMail: $form->isIncludeFormCopyInAdminMail(),
            customerSubject: $form->getCustomerSubject(),
            customerTextBlocks: array_map(static fn (array $block): array => [
                'type' => 'text_block',
                'text' => $block['text'],
                'conditions' => $block['conditions'] ?? null,
            ], $form->getCustomerTextBlocks()),
            includeReceiptInCustomerMail: $form->isIncludeReceiptInCustomerMail(),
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
            customerEmailToField: $form->getCustomerEmailToField(),
            receivers: $receivers,
            steps: array_map(
                WizardStepResource::fromEntity(...),
                $form->getOrderedSteps()
            ),
            fixedAmount: $form->getFixedAmount(),
            renderVariant: $form->getRenderVariant()->value,
        );
    }
}
