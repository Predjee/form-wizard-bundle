<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;

/**
 * Extend this class to add data to the form; do not implement the interface yourself.
 *
 * @api
 */
#[ORM\MappedSuperclass]
abstract class BaseWizardForm implements WizardFormInterface
{
    public const string RESOURCE_KEY = 'fw_forms';

    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'title', type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(name: 'enabled', type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'published', type: 'boolean', options: [
        'default' => true,
    ])]
    private bool $published = true;

    #[ORM\Column(name: 'captcha_enabled', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $captchaEnabled = false;

    #[ORM\Column(name: 'retention_months', type: 'integer', nullable: true)]
    private ?int $retentionMonths = 12;

    #[ORM\Column(name: 'locale', type: 'string', length: 15, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column(name: 'show_summary', type: 'boolean')]
    private bool $showSummary = false;

    /**
     * @var list<array<string, mixed>>|null
     */
    #[ORM\Column(name: 'webhooks', type: 'json', nullable: true)]
    private ?array $webhooks = null;

    #[ORM\Embedded(class: MailSettings::class, columnPrefix: false)]
    private MailSettings $mailSettings;

    #[ORM\Embedded(class: AvailabilitySettings::class, columnPrefix: false)]
    private AvailabilitySettings $availabilitySettings;

    #[ORM\Embedded(class: CompletionMessages::class, columnPrefix: false)]
    private CompletionMessages $completionMessages;

    /**
     * @var Collection<int, WizardStep>
     */
    #[ORM\OneToMany(targetEntity: WizardStep::class, mappedBy: 'form', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy([
        'position' => 'ASC',
    ])]
    private Collection $steps;

    #[ORM\Column(name: 'revision', type: 'integer')]
    private int $revision = 1;

    #[ORM\Column(name: 'kind', type: 'string', length: 64, options: [
        'default' => 'form',
    ])]
    private string $kind = 'form';

    #[ORM\Column(name: 'render_variant', length: 50, enumType: WizardRenderVariant::class)]
    private WizardRenderVariant $renderVariant = WizardRenderVariant::Card;

    #[ORM\Column(name: 'trashed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $trashedAt = null;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->steps = new ArrayCollection();
        $this->mailSettings = new MailSettings();
        $this->availabilitySettings = new AvailabilitySettings();
        $this->completionMessages = new CompletionMessages();
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public static function getResourceKey(): string
    {
        return self::RESOURCE_KEY;
    }

    public function getResourceId(): int|string
    {
        return $this->uuid;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('Title cannot be empty.');
        }
        $this->title = $title;
        return $this;
    }

    public function isCaptchaEnabled(): bool
    {
        return $this->captchaEnabled;
    }

    public function setCaptchaEnabled(bool $captchaEnabled): self
    {
        $this->captchaEnabled = $captchaEnabled;

        return $this;
    }

    public function getRetentionMonths(): ?int
    {
        return $this->retentionMonths;
    }

    public function setRetentionMonths(?int $retentionMonths): self
    {
        $this->retentionMonths = $retentionMonths;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * @return list<Webhook>
     */
    public function getWebhooks(): array
    {
        return array_values(array_filter(array_map(Webhook::fromArray(...), $this->webhooks ?? [])));
    }

    /**
     * @param list<Webhook> $webhooks
     */
    public function setWebhooks(array $webhooks): self
    {
        $this->webhooks = $webhooks === [] ? null : array_map(static fn (Webhook $webhook): array => $webhook->toArray(), $webhooks);

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): self
    {
        $this->published = $published;

        return $this;
    }

    /**
     * @deprecated since 1.0, has no effect; the status is isPublished(). Removed with its column after 1.0.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @deprecated since 1.0, has no effect; the status is isPublished(). Removed with its column after 1.0.
     */
    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;
        return $this;
    }

    public function getShowSummary(): bool
    {
        return $this->showSummary;
    }

    public function setShowSummary(bool $showSummary = false): self
    {
        $this->showSummary = $showSummary;
        return $this;
    }

    /**
     * @internal
     */
    public function getMailSettings(): MailSettings
    {
        return $this->mailSettings;
    }

    /**
     * @internal
     */
    public function setMailSettings(MailSettings $mailSettings): self
    {
        $this->mailSettings = $mailSettings;

        return $this;
    }

    /**
     * @internal
     */
    public function getAvailabilitySettings(): AvailabilitySettings
    {
        return $this->availabilitySettings;
    }

    /**
     * @internal
     */
    public function setAvailabilitySettings(AvailabilitySettings $availabilitySettings): self
    {
        $this->availabilitySettings = $availabilitySettings;

        return $this;
    }

    /**
     * @internal
     */
    public function getCompletionMessages(): CompletionMessages
    {
        return $this->completionMessages;
    }

    /**
     * @internal
     */
    public function setCompletionMessages(CompletionMessages $completionMessages): self
    {
        $this->completionMessages = $completionMessages;

        return $this;
    }

    /**
     * @internal
     *
     * @return Collection<int, WizardStep>
     */
    public function getSteps(): Collection
    {
        return $this->steps;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getRenderVariant(): WizardRenderVariant
    {
        return $this->renderVariant;
    }

    public function setRenderVariant(WizardRenderVariant $renderVariant): self
    {
        $this->renderVariant = $renderVariant;
        return $this;
    }

    /**
     * @internal
     */
    public function addStep(WizardStep $step): self
    {
        if (! $this->steps->contains($step)) {
            $this->steps->add($step);
            $step->setForm($this);
        }
        return $this;
    }

    /**
     * @internal
     */
    public function removeStep(WizardStep $step): self
    {
        $this->steps->removeElement($step);
        return $this;
    }

    /**
     * @internal
     *
     * @return list<WizardStep>
     */
    public function getOrderedSteps(): array
    {
        $steps = $this->steps->toArray();

        usort(
            $steps,
            static fn (WizardStep $a, WizardStep $b): int =>
                $a->getPosition() <=> $b->getPosition()
        );

        return $steps;
    }

    /**
     * @internal
     */
    public function clearSteps(): self
    {
        $this->steps->clear();
        return $this;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function bumpRevision(): void
    {
        $this->revision++;
    }

    public function isMultiStep(): bool
    {
        return $this->steps->count() > 1;
    }

    public function moveToTrash(\DateTimeImmutable $at): void
    {
        $this->trashedAt ??= $at;
    }

    public function restoreFromTrash(): void
    {
        $this->trashedAt = null;
    }

    public function isTrashed(): bool
    {
        return $this->trashedAt !== null;
    }

    public function getTrashedAt(): ?\DateTimeImmutable
    {
        return $this->trashedAt;
    }
}
