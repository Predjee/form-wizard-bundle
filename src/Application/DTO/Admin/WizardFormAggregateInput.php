<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\DTO\Admin;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Application\View\WizardRenderVariant;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Tools\PHPStan\Types;

/**
 * @phpstan-import-type SuccessLink from Types
 */
final readonly class WizardFormAggregateInput
{
    /**
     * @param SuccessLink|null $successLink
     * @param WizardReceiverInput[]|null $receivers
     * @param WizardStepInput[]|null $steps
     */
    public function __construct(
        public ?string $id = null,
        #[Assert\NotBlank]
        public string $title = '',
        public ?bool $enabled = null,
        public ?bool $showSummary = null,
        public ?bool $showReceipt = null,
        public ?PaymentMode $paymentMode = null,
        public ?string $submitLabel = null,
        public ?string $successTitle = null,
        public ?string $successText = null,
        public ?array $successLink = null,
        public ?string $subject = null,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?string $mailTextAdmin = null,
        public ?string $mailTextCustomer = null,
        public ?bool $disableAdminMails = null,
        public ?bool $disableCustomerMails = null,
        public ?bool $includeFormCopyInCustomerMail = null,
        public ?bool $includeReceiptInAdminMail = null,
        public ?bool $includeFormCopyInAdminMail = null,
        public ?string $customerSubject = null,
        /**
         * @var list<array<string, mixed>>|null
         */
        public ?array $customerTextBlocks = null,
        public ?bool $includeReceiptInCustomerMail = null,
        public ?string $mailBrandColor = null,
        /**
         * @var array<string, mixed>|null
         */
        public ?array $mailLogo = null,
        public ?string $mailFooterText = null,
        public ?string $mailTemplate = null,
        public ?bool $failedMailEnabled = null,
        public ?string $failedMailSubject = null,
        public ?string $paymentFailedText = null,
        public ?bool $reminderMailEnabled = null,
        #[Assert\Range(min: 1, max: StatusMail::MAX_AFTER_HOURS)]
        public ?int $reminderMailAfterHours = null,
        public ?string $reminderMailSubject = null,
        public ?string $reminderMailText = null,
        public ?string $customerEmailToField = null,
        #[Assert\Valid]
        public ?array $receivers = null,
        #[Assert\Valid]
        public ?array $steps = null,
        public ?string $paymentProvider = null,
        public ?string $fixedAmount = null,
        public ?WizardRenderVariant $renderVariant = null,
        public ?string $paymentPendingTitle = null,
        public ?string $paymentPendingText = null,
        public ?string $paymentFailedTitle = null,
        public ?string $failedMailText = null,
        public ?bool $published = null,
        /**
         * @var list<array<string, mixed>>|null
         */
        public ?array $webhooks = null,
        public ?string $currency = null,
        public ?string $openUntil = null,
        public ?string $closedMessage = null,
        public ?int $maxRegistrations = null,
        public ?bool $discountCodesEnabled = null,
        public ?string $retentionMonths = null,
        public ?bool $captchaEnabled = null,
    ) {
    }
}
