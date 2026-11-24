<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Application\View\WizardRenderVariant;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Model\Form\AvailabilitySettings;
use Yiggle\FormWizardBundle\Domain\Model\Form\CompletionMessages;
use Yiggle\FormWizardBundle\Domain\Model\Form\MailSettings;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;

#[ORM\Entity(repositoryClass: WizardFormRepository::class)]
#[ORM\Table(name: 'fw_forms')]
class WizardForm implements WizardFormInterface
{
    public const string RESOURCE_KEY = 'fw_forms';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $uuid;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(type: 'boolean', options: [
        'default' => true,
    ])]
    private bool $published = true;

    #[ORM\Column(type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $captchaEnabled = false;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $retentionMonths = 12;

    #[ORM\Column(type: 'boolean')]
    private bool $showSummary = false;

    /**
     * @var list<array<string, mixed>>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $webhooks = null;

    #[ORM\Embedded(class: MailSettings::class, columnPrefix: false)]
    private MailSettings $mailSettings;

    #[ORM\Embedded(class: PaymentSettings::class, columnPrefix: false)]
    private PaymentSettings $paymentSettings;

    #[ORM\Embedded(class: AvailabilitySettings::class, columnPrefix: false)]
    private AvailabilitySettings $availabilitySettings;

    #[ORM\Embedded(class: CompletionMessages::class, columnPrefix: false)]
    private CompletionMessages $completionMessages;

    /**
     * @var Collection<int, WizardStepInterface>
     */
    #[ORM\OneToMany(targetEntity: WizardStepInterface::class, mappedBy: 'form', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy([
        'position' => 'ASC',
    ])]
    private Collection $steps;

    /**
     * @var Collection<int, WizardSubmissionInterface>
     */
    #[ORM\OneToMany(targetEntity: WizardSubmissionInterface::class, mappedBy: 'form', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy([
        'createdAt' => 'DESC',
    ])]
    private Collection $submissions;

    #[ORM\Column(type: 'integer')]
    private int $revision = 1;

    #[ORM\Column(length: 50, enumType: WizardRenderVariant::class)]
    private WizardRenderVariant $renderVariant = WizardRenderVariant::Card;

    public function __construct(?string $uuid = null)
    {
        $this->uuid = $uuid ?: Uuid::v7()->toRfc4122();
        $this->steps = new ArrayCollection();
        $this->submissions = new ArrayCollection();
        $this->mailSettings = new MailSettings();
        $this->paymentSettings = new PaymentSettings();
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

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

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

    public function getMailSettings(): MailSettings
    {
        return $this->mailSettings;
    }

    public function setMailSettings(MailSettings $mailSettings): self
    {
        $this->mailSettings = $mailSettings;

        return $this;
    }

    public function getPaymentSettings(): PaymentSettings
    {
        return $this->paymentSettings;
    }

    public function setPaymentSettings(PaymentSettings $paymentSettings): self
    {
        $this->paymentSettings = $paymentSettings;

        return $this;
    }

    public function getAvailabilitySettings(): AvailabilitySettings
    {
        return $this->availabilitySettings;
    }

    public function setAvailabilitySettings(AvailabilitySettings $availabilitySettings): self
    {
        $this->availabilitySettings = $availabilitySettings;

        return $this;
    }

    public function getCompletionMessages(): CompletionMessages
    {
        return $this->completionMessages;
    }

    public function setCompletionMessages(CompletionMessages $completionMessages): self
    {
        $this->completionMessages = $completionMessages;

        return $this;
    }

    /**
     * @return Collection<int, WizardStepInterface>
     */
    public function getSteps(): Collection
    {
        return $this->steps;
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

    public function addStep(WizardStepInterface $step): self
    {
        assert($step instanceof WizardStep);

        if (! $this->steps->contains($step)) {
            $this->steps->add($step);
            $step->setForm($this);
        }
        return $this;
    }

    public function removeStep(WizardStepInterface $step): self
    {
        assert($step instanceof WizardStep);
        $this->steps->removeElement($step);
        return $this;
    }

    /**
     * @return list<WizardStepInterface>
     */
    public function getOrderedSteps(): array
    {
        $steps = $this->steps->toArray();

        usort(
            $steps,
            static fn (WizardStepInterface $a, WizardStepInterface $b): int =>
                $a->getPosition() <=> $b->getPosition()
        );

        return $steps;
    }

    public function clearSteps(): self
    {
        $this->steps->clear();
        return $this;
    }

    /**
     * @return Collection<int, WizardSubmissionInterface>
     */
    public function getSubmissions(): Collection
    {
        return $this->submissions;
    }

    public function addSubmission(WizardSubmissionInterface $submission): self
    {
        assert($submission instanceof WizardSubmission);
        if (! $this->submissions->contains($submission)) {
            $this->submissions->add($submission);
            $submission->setForm($this);
        }
        return $this;
    }

    public function removeSubmission(WizardSubmissionInterface $submission): self
    {
        assert($submission instanceof WizardSubmission);
        $this->submissions->removeElement($submission);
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
}
