<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Model;

use Yiggle\FormWizardBundle\Application\View\WizardRenderVariant;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Model\Form\AvailabilitySettings;
use Yiggle\FormWizardBundle\Domain\Model\Form\CompletionMessages;
use Yiggle\FormWizardBundle\Domain\Model\Form\MailSettings;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;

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

    public function getShowSummary(): bool;

    public function setShowSummary(bool $showSummary = false): self;

    public function getMailSettings(): MailSettings;

    public function setMailSettings(MailSettings $mailSettings): self;

    public function getPaymentSettings(): PaymentSettings;

    public function setPaymentSettings(PaymentSettings $paymentSettings): self;

    public function getAvailabilitySettings(): AvailabilitySettings;

    public function setAvailabilitySettings(AvailabilitySettings $availabilitySettings): self;

    public function getCompletionMessages(): CompletionMessages;

    public function setCompletionMessages(CompletionMessages $completionMessages): self;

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
