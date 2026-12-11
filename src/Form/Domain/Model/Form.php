<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;

/**
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_forms')]
final class Form implements FormInterface
{
    public const string RESOURCE_KEY = 'hive_forms';

    #[ORM\Id]
    #[ORM\Column(name: 'uuid', type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(name: 'title', type: 'string', length: 255)]
    private string $title = '';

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

    #[ORM\Column(name: 'follow_up', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $followUp = false;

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
     * @var Collection<int, Step>
     */
    #[ORM\OneToMany(targetEntity: Step::class, mappedBy: 'form', cascade: ['persist', 'remove'], orphanRemoval: true)]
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

    #[ORM\Column(name: 'render_variant', length: 50, enumType: RenderVariant::class)]
    private RenderVariant $renderVariant = RenderVariant::Card;

    #[ORM\Column(name: 'trashed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $trashedAt = null;

    public function __construct(?string $uuid = null, ?string $kind = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->kind = $kind ?? $this->kind;
        $this->steps = new ArrayCollection();
        $this->mailSettings = new MailSettings();
        $this->availabilitySettings = new AvailabilitySettings();
        $this->completionMessages = new CompletionMessages();
    }

    /**
     * The bundle's Form behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(FormInterface $form): self
    {
        return $form instanceof self ? $form : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $form::class));
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public static function getResourceKey(): string
    {
        return self::RESOURCE_KEY;
    }

    public function getResourceId(): string
    {
        return $this->uuid;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function rename(string $title): self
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

    public function requireCaptcha(bool $captchaEnabled): self
    {
        $this->captchaEnabled = $captchaEnabled;

        return $this;
    }

    public function getRetentionMonths(): ?int
    {
        return $this->retentionMonths;
    }

    public function keepSubmissionsFor(?int $retentionMonths): self
    {
        $this->retentionMonths = $retentionMonths;
        if ($retentionMonths !== null && $retentionMonths < 0) {
            throw new \InvalidArgumentException('Submissions cannot be kept for less than no time.');
        }

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function changeLocale(?string $locale): self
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
    public function connectWebhooks(array $webhooks): self
    {
        $this->webhooks = $webhooks === [] ? null : array_map(static fn (Webhook $webhook): array => $webhook->toArray(), $webhooks);

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function publish(): void
    {
        $this->published = true;
    }

    public function unpublish(): void
    {
        $this->published = false;
    }

    public function getShowSummary(): bool
    {
        return $this->showSummary;
    }

    public function showSummaryAfterSending(bool $showSummary = false): self
    {
        $this->showSummary = $showSummary;
        return $this;
    }

    public function followsUpSubmissions(): bool
    {
        return $this->followUp;
    }

    public function followUpSubmissions(bool $followUp): self
    {
        $this->followUp = $followUp;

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
    public function changeMailSettings(MailSettings $mailSettings): self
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
    public function changeAvailability(AvailabilitySettings $availabilitySettings): self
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
    public function changeCompletionMessages(CompletionMessages $completionMessages): self
    {
        $this->completionMessages = $completionMessages;

        return $this;
    }

    /**
     * @internal
     *
     * @return Collection<int, Step>
     */
    public function getSteps(): Collection
    {
        return $this->steps;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getRenderVariant(): RenderVariant
    {
        return $this->renderVariant;
    }

    public function renderAs(RenderVariant $renderVariant): self
    {
        $this->renderVariant = $renderVariant;
        return $this;
    }

    /**
     * @internal
     */
    public function addStep(Step $step): self
    {
        if (! $this->steps->contains($step)) {
            $this->steps->add($step);
            $step->attachTo($this);
        }
        return $this;
    }

    /**
     * @internal
     */
    public function removeStep(Step $step): self
    {
        $this->steps->removeElement($step);
        return $this;
    }

    /**
     * @internal
     *
     * @return list<Step>
     */
    public function getOrderedSteps(): array
    {
        $steps = $this->steps->toArray();

        usort(
            $steps,
            static fn (Step $a, Step $b): int =>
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
