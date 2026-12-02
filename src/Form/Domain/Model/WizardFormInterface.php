<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;

/**
 * @api
 */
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
     * The form's language (ADR 001): null means the application's default locale.
     */
    public function getLocale(): ?string;

    public function setLocale(?string $locale): self;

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

    /**
     * @deprecated since 1.0, has no effect; the status is isPublished(). Removed with its column after 1.0.
     */
    public function isEnabled(): bool;

    /**
     * @deprecated since 1.0, has no effect; the status is isPublished(). Removed with its column after 1.0.
     */
    public function setEnabled(bool $enabled): self;

    public function getShowSummary(): bool;

    public function setShowSummary(bool $showSummary = false): self;

    public function getMailSettings(): MailSettings;

    public function setMailSettings(MailSettings $mailSettings): self;

    public function getAvailabilitySettings(): AvailabilitySettings;

    public function setAvailabilitySettings(AvailabilitySettings $availabilitySettings): self;

    public function getCompletionMessages(): CompletionMessages;

    public function setCompletionMessages(CompletionMessages $completionMessages): self;

    /**
     * @return iterable<int, WizardStep>
     */
    public function getSteps(): iterable;

    public function getRenderVariant(): WizardRenderVariant;

    public function setRenderVariant(WizardRenderVariant $renderVariant): self;

    public function addStep(WizardStep $step): self;

    public function removeStep(WizardStep $step): self;

    /**
     * @return list<WizardStep>
     */
    public function getOrderedSteps(): array;

    public function clearSteps(): self;

    public function getRevision(): int;

    public function bumpRevision(): void;

    public function isMultiStep(): bool;

    /**
     * Removing a form in the admin trashes it; the data stays until the trash item is removed for good (ADR 004).
     */
    public function moveToTrash(\DateTimeImmutable $at): void;

    public function restoreFromTrash(): void;

    public function isTrashed(): bool;

    public function getTrashedAt(): ?\DateTimeImmutable;
}
