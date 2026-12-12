<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Yiggle\Hive\Form\Domain\Webhook\Webhook;

/**
 * Hosts extend BaseForm and never implement this interface, so a minor release may add methods.
 * The steps and the mail, availability and completion settings are edited in the admin only, hence `@internal`.
 *
 * @api
 * @use-only
 */
interface FormInterface
{
    /**
     * Retention choices in months; 0 keeps submissions forever.
     */
    public const array RETENTION_CHOICES = [3, 6, 12, 24, 0];

    public function getUuid(): string;

    public static function getResourceKey(): string;

    public function getResourceId(): int|string;

    public function getTitle(): string;

    public function rename(string $title): self;

    public function isCaptchaEnabled(): bool;

    public function requireCaptcha(bool $captchaEnabled): self;

    /**
     * Months to keep submissions: null follows the bundle default, 0 keeps them forever.
     */
    public function getRetentionMonths(): ?int;

    public function keepSubmissionsFor(?int $retentionMonths): self;

    /**
     * The form's language: null means the application's default locale.
     */
    public function getLocale(): ?string;

    public function changeLocale(?string $locale): self;

    /**
     * @return list<Webhook>
     */
    public function getWebhooks(): array;

    /**
     * @param list<Webhook> $webhooks
     */
    public function connectWebhooks(array $webhooks): self;

    public function isPublished(): bool;

    /**
     * @internal
     */
    public function publish(): void;

    /**
     * @internal
     */
    public function unpublish(): void;

    public function getShowSummary(): bool;

    public function showSummaryAfterSending(bool $showSummary = false): self;

    /**
     * Whether editors mark each submission as handled once they followed it up.
     */
    public function followsUpSubmissions(): bool;

    public function followUpSubmissions(bool $followUp): self;

    /**
     * @internal
     */
    public function getMailSettings(): MailSettings;

    /**
     * @internal
     */
    public function changeMailSettings(MailSettings $mailSettings): self;

    /**
     * @internal
     */
    public function getAvailabilitySettings(): AvailabilitySettings;

    /**
     * @internal
     */
    public function changeAvailability(AvailabilitySettings $availabilitySettings): self;

    /**
     * @internal
     */
    public function getCompletionMessages(): CompletionMessages;

    /**
     * @internal
     */
    public function changeCompletionMessages(CompletionMessages $completionMessages): self;

    /**
     * @internal
     *
     * @return iterable<int, Step>
     */
    public function getSteps(): iterable;

    /**
     * Key of the form kind; `form` for the bundle's own forms.
     */
    public function getKind(): string;

    public function getRenderVariant(): RenderVariant;

    public function renderAs(RenderVariant $renderVariant): self;

    /**
     * @internal
     */
    public function addStep(Step $step): self;

    /**
     * @internal
     */
    public function removeStep(Step $step): self;

    /**
     * @internal
     *
     * @return list<Step>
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
     * Removing a form in the admin trashes it; the data stays until the trash item is removed for good.
     */
    public function moveToTrash(\DateTimeImmutable $at): void;

    public function restoreFromTrash(): void;

    public function isTrashed(): bool;

    public function getTrashedAt(): ?\DateTimeImmutable;
}
