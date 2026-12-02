<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardRenderVariant;

/**
 * @phpstan-type SuccessLink array{route?: string, url?: string, label?: string, target?: string}
 *
 * @internal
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
        public ?string $paymentFailedText = null,
        public ?string $customerEmailToField = null,
        #[Assert\Valid]
        public ?array $receivers = null,
        #[Assert\Valid]
        public ?array $steps = null,
        public ?WizardRenderVariant $renderVariant = null,
        public ?string $paymentPendingTitle = null,
        public ?string $paymentPendingText = null,
        public ?string $paymentFailedTitle = null,
        public ?bool $published = null,
        /**
         * @var list<array<string, mixed>>|null
         */
        public ?array $webhooks = null,
        public ?string $openUntil = null,
        public ?string $closedMessage = null,
        public ?int $maxRegistrations = null,
        // Sulu's single select sends the numeric choices as numbers and "default" as a string.
        public int|string|null $retentionMonths = null,
        public ?bool $captchaEnabled = null,
        public ?string $locale = null,
        public ?int $revision = null,
        // Derived switches (ADR 015): null keeps the behaviour of clients that only send the values.
        public ?bool $limitRegistrations = null,
        public ?bool $closeOnDate = null,
        public ?bool $redirectAfterSending = null,
        public ?bool $sendAdminMails = null,
        public ?bool $sendCustomerMails = null,
    ) {
    }
}
