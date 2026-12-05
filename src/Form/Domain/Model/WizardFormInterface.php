<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;

/**
 * Hosts extend BaseWizardForm and never implement this interface, so a minor release may add methods (ADR 005).
 * The steps and the mail, availability and completion settings are edited in the admin only, hence `@internal`.
 *
 * @api
 * @use-only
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

    /**
     * @internal
     */
    public function getMailSettings(): MailSettings;

    /**
     * @internal
     */
    public function setMailSettings(MailSettings $mailSettings): self;

    /**
     * @internal
     */
    public function getAvailabilitySettings(): AvailabilitySettings;

    /**
     * @internal
     */
    public function setAvailabilitySettings(AvailabilitySettings $availabilitySettings): self;

    /**
     * @internal
     */
    public function getCompletionMessages(): CompletionMessages;

    /**
     * @internal
     */
    public function setCompletionMessages(CompletionMessages $completionMessages): self;

    /**
     * @internal
     *
     * @return iterable<int, WizardStep>
     */
    public function getSteps(): iterable;

    /**
     * Key of the form kind (FW-992); `form` for the bundle's own forms.
     */
    public function getKind(): string;

    /**
     * Set once, when the form is created.
     *
     * @internal
     */
    public function setKind(string $kind): self;

    public function getRenderVariant(): WizardRenderVariant;

    public function setRenderVariant(WizardRenderVariant $renderVariant): self;

    /**
     * @internal
     */
    public function addStep(WizardStep $step): self;

    /**
     * @internal
     */
    public function removeStep(WizardStep $step): self;

    /**
     * @internal
     *
     * @return list<WizardStep>
     */
    public function getOrderedSteps(): array;

    /**
     * @internal
     */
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
