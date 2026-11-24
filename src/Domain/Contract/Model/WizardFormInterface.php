<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Model;

use Yiggle\FormWizardBundle\Application\View\WizardRenderVariant;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;

interface WizardFormInterface
{
    /**
     * Retention choices in months; 0 keeps submissions forever.
     */
    public const array RETENTION_CHOICES = [3, 6, 12, 24, 0];

    public function getUuid(): string;

    public static function getResourceKey(): string;

    public function getResourceId(): int|string;

    public function getTitle(): string;

    public function setTitle(string $title): self;

    public function isCaptchaEnabled(): bool;

    public function setCaptchaEnabled(bool $captchaEnabled): self;

    /**
     * Months to keep submissions: null follows the bundle default, 0 keeps them forever.
     */
    public function getRetentionMonths(): ?int;

    public function setRetentionMonths(?int $retentionMonths): self;

    public function isDiscountCodesEnabled(): bool;

    public function setDiscountCodesEnabled(bool $discountCodesEnabled): self;

    public function getMaxRegistrations(): ?int;

    public function setMaxRegistrations(?int $maxRegistrations): self;

    public function getClosedMessage(): ?string;

    public function setClosedMessage(?string $closedMessage): self;

    public function getOpenUntil(): ?\DateTimeImmutable;

    public function setOpenUntil(?\DateTimeImmutable $openUntil): self;

    public function getCurrency(): string;

    public function setCurrency(string $currency): self;

    /**
     * @return list<Webhook>
     */
    public function getWebhooks(): array;

    /**
     * @param list<Webhook> $webhooks
     */
    public function setWebhooks(array $webhooks): self;

    public function isPublished(): bool;

    public function setPublished(bool $published): self;

    public function isEnabled(): bool;

    public function setEnabled(bool $enabled): self;

    public function getShowReceipt(): bool;

    public function setShowReceipt(bool $showReceipt = false): self;

    public function getShowSummary(): bool;

    public function setShowSummary(bool $showSummary = false): self;

    public function getSubmitLabel(): ?string;

    public function setSubmitLabel(?string $submitLabel): self;

    public function getPaymentPendingTitle(): ?string;

    public function setPaymentPendingTitle(?string $paymentPendingTitle): self;

    public function getPaymentPendingText(): ?string;

    public function setPaymentPendingText(?string $paymentPendingText): self;

    public function getPaymentFailedTitle(): ?string;

    public function setPaymentFailedTitle(?string $paymentFailedTitle): self;

    public function getPaymentFailedText(): ?string;

    public function setPaymentFailedText(?string $paymentFailedText): self;

    public function getSuccessTitle(): ?string;

    public function setSuccessTitle(?string $successTitle): self;

    public function getSuccessText(): ?string;

    public function setSuccessText(?string $successText): self;

    /**
     * @return array<string, mixed>|null
     */
    public function getSuccessLink(): ?array;

    /**
     * @param array<string, mixed>|null $successLink
     */
    public function setSuccessLink(?array $successLink): self;

    public function getSubject(): ?string;

    public function setSubject(?string $subject): self;

    public function getFromEmail(): ?string;

    public function setFromEmail(?string $fromEmail): self;

    public function getFromName(): ?string;

    public function setFromName(?string $fromName): self;

    public function getMailTextAdmin(): ?string;

    public function setMailTextAdmin(?string $mailTextAdmin): self;

    public function getMailTextCustomer(): ?string;

    public function setMailTextCustomer(?string $mailTextCustomer): self;

    public function isDisableAdminMails(): bool;

    public function setDisableAdminMails(bool $disableAdminMails): self;

    public function isDisableCustomerMails(): bool;

    public function setDisableCustomerMails(bool $disableCustomerMails): self;

    public function isIncludeFormCopyInCustomerMail(): bool;

    public function setIncludeFormCopyInCustomerMail(bool $includeFormCopyInCustomerMail): self;

    public function isIncludeFormCopyInAdminMail(): bool;

    public function setIncludeFormCopyInAdminMail(bool $includeFormCopyInAdminMail): self;

    public function getCustomerSubject(): ?string;

    public function setCustomerSubject(?string $customerSubject): self;

    /**
     * Extra text blocks for the customer mail, each shown when its rule is met.
     *
     * @return list<array{text: string, conditions?: array<string, mixed>}>
     */
    public function getCustomerTextBlocks(): array;

    /**
     * @param list<array{text: string, conditions?: array<string, mixed>}> $customerTextBlocks
     */
    public function setCustomerTextBlocks(array $customerTextBlocks): self;

    public function getMailBranding(): MailBranding;

    public function setMailBranding(MailBranding $branding): self;

    /**
     * Settings of a customer mail sent for a payment status, such as a failed payment or a reminder.
     */
    public function getStatusMail(StatusMailType $type): StatusMail;

    public function setStatusMail(StatusMailType $type, StatusMail $mail): self;

    public function isIncludeReceiptInAdminMail(): bool;

    public function setIncludeReceiptInAdminMail(bool $includeReceiptInAdminMail): self;

    public function isIncludeReceiptInCustomerMail(): bool;

    public function setIncludeReceiptInCustomerMail(bool $includeReceiptInCustomerMail): self;

    /**
     * @return array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}>
     */
    public function getReceivers(): array;

    /**
     * @param array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}>|null $receivers
     */
    public function setReceivers(?array $receivers): self;

    public function getCustomerEmailToField(): ?string;

    public function setCustomerEmailToField(?string $customerEmailToField): self;

    public function getPaymentMode(): PaymentMode;

    public function setPaymentMode(PaymentMode $paymentMode): self;

    public function getPaymentProvider(): ?string;

    public function setPaymentProvider(?string $paymentProvider): self;

    public function getFixedAmount(): ?string;

    public function setFixedAmount(?string $amount): self;

    /**
     * @return iterable<int, WizardStepInterface>
     */
    public function getSteps(): iterable;

    public function getRenderVariant(): WizardRenderVariant;

    public function setRenderVariant(WizardRenderVariant $renderVariant): self;

    public function addStep(WizardStepInterface $step): self;

    public function removeStep(WizardStepInterface $step): self;

    /**
     * @return list<WizardStepInterface>
     */
    public function getOrderedSteps(): array;

    public function clearSteps(): self;

    /**
     * @return iterable<int, WizardSubmissionInterface>
     */
    public function getSubmissions(): iterable;

    public function addSubmission(WizardSubmissionInterface $submission): self;

    public function removeSubmission(WizardSubmissionInterface $submission): self;

    public function getRevision(): int;

    public function bumpRevision(): void;

    public function isMultiStep(): bool;
}
