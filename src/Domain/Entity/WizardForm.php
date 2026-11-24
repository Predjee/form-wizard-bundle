<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Application\View\WizardRenderVariant;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Model\Webhook\Webhook;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;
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

    #[ORM\Column(type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $discountCodesEnabled = false;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $maxRegistrations = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $closedMessage = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $openUntil = null;

    #[ORM\Column(type: 'string', length: 3, options: [
        'default' => 'EUR',
    ])]
    private string $currency = 'EUR';

    #[ORM\Column(type: 'boolean')]
    private bool $showSummary = false;

    #[ORM\Column(type: 'boolean')]
    private bool $showReceipt = false;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $submitLabel = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $successTitle = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $successText = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $paymentPendingTitle = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $paymentPendingText = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $paymentFailedTitle = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $paymentFailedText = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $successLink = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $fromEmail = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $fromName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $mailTextAdmin = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $mailTextCustomer = null;

    #[ORM\Column(type: 'boolean')]
    private bool $disableAdminMails = false;

    #[ORM\Column(type: 'boolean')]
    private bool $disableCustomerMails = false;

    #[ORM\Column(type: 'boolean')]
    private bool $includeFormCopyInCustomerMail = false;

    #[ORM\Column(type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $includeReceiptInAdminMail = false;

    #[ORM\Column(type: 'boolean', options: [
        'default' => true,
    ])]
    private bool $includeFormCopyInAdminMail = true;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $customerSubject = null;

    /**
     * @var list<array{text: string, conditions?: array<string, mixed>}>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $customerTextBlocks = null;

    /**
     * @var array<string, array<string, mixed>>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $statusMails = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $mailBranding = null;

    #[ORM\Column(type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $includeReceiptInCustomerMail = false;

    /**
     * @var array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $receivers = null;

    /**
     * @var list<array<string, mixed>>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $webhooks = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $customerEmailToField = null;

    #[ORM\Column(length: 50, enumType: PaymentMode::class)]
    private PaymentMode $paymentMode = PaymentMode::None;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $paymentProvider = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $fixedAmount = null;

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

    public function isDiscountCodesEnabled(): bool
    {
        return $this->discountCodesEnabled;
    }

    public function setDiscountCodesEnabled(bool $discountCodesEnabled): self
    {
        $this->discountCodesEnabled = $discountCodesEnabled;

        return $this;
    }

    public function getMaxRegistrations(): ?int
    {
        return $this->maxRegistrations;
    }

    public function setMaxRegistrations(?int $maxRegistrations): self
    {
        $this->maxRegistrations = $maxRegistrations;

        return $this;
    }

    public function getClosedMessage(): ?string
    {
        return $this->closedMessage;
    }

    public function setClosedMessage(?string $closedMessage): self
    {
        $this->closedMessage = $closedMessage;

        return $this;
    }

    public function getOpenUntil(): ?\DateTimeImmutable
    {
        return $this->openUntil;
    }

    public function setOpenUntil(?\DateTimeImmutable $openUntil): self
    {
        $this->openUntil = $openUntil;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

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

    public function getShowReceipt(): bool
    {
        return $this->showReceipt;
    }

    public function setShowReceipt(bool $showReceipt = false): self
    {
        $this->showReceipt = $showReceipt;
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

    public function getSubmitLabel(): ?string
    {
        return $this->submitLabel;
    }

    public function setSubmitLabel(?string $submitLabel): self
    {
        $this->submitLabel = $submitLabel;
        return $this;
    }

    public function getPaymentPendingTitle(): ?string
    {
        return $this->paymentPendingTitle;
    }

    public function setPaymentPendingTitle(?string $paymentPendingTitle): self
    {
        $this->paymentPendingTitle = $paymentPendingTitle;

        return $this;
    }

    public function getPaymentPendingText(): ?string
    {
        return $this->paymentPendingText;
    }

    public function setPaymentPendingText(?string $paymentPendingText): self
    {
        $this->paymentPendingText = $paymentPendingText;

        return $this;
    }

    public function getPaymentFailedTitle(): ?string
    {
        return $this->paymentFailedTitle;
    }

    public function setPaymentFailedTitle(?string $paymentFailedTitle): self
    {
        $this->paymentFailedTitle = $paymentFailedTitle;

        return $this;
    }

    public function getPaymentFailedText(): ?string
    {
        return $this->paymentFailedText;
    }

    public function setPaymentFailedText(?string $paymentFailedText): self
    {
        $this->paymentFailedText = $paymentFailedText;

        return $this;
    }

    public function getSuccessTitle(): ?string
    {
        return $this->successTitle;
    }

    public function setSuccessTitle(?string $successTitle): self
    {
        $this->successTitle = $successTitle;
        return $this;
    }

    public function getSuccessText(): ?string
    {
        return $this->successText;
    }

    public function setSuccessText(?string $successText): self
    {
        $this->successText = $successText;
        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSuccessLink(): ?array
    {
        return $this->successLink;
    }

    /**
     * @param array<string, mixed>|null $successLink
     */
    public function setSuccessLink(?array $successLink): self
    {
        $this->successLink = $successLink;
        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): self
    {
        $this->subject = $subject;
        return $this;
    }

    public function getFromEmail(): ?string
    {
        return $this->fromEmail;
    }

    public function setFromEmail(?string $fromEmail): self
    {
        $this->fromEmail = $fromEmail !== null ? strtolower(trim($fromEmail)) : null;
        return $this;
    }

    public function getFromName(): ?string
    {
        return $this->fromName;
    }

    public function setFromName(?string $fromName): self
    {
        $this->fromName = $fromName;
        return $this;
    }

    public function getMailTextAdmin(): ?string
    {
        return $this->mailTextAdmin;
    }

    public function setMailTextAdmin(?string $mailTextAdmin): self
    {
        $this->mailTextAdmin = $mailTextAdmin;
        return $this;
    }

    public function getMailTextCustomer(): ?string
    {
        return $this->mailTextCustomer;
    }

    public function setMailTextCustomer(?string $mailTextCustomer): self
    {
        $this->mailTextCustomer = $mailTextCustomer;
        return $this;
    }

    public function isDisableAdminMails(): bool
    {
        return $this->disableAdminMails;
    }

    public function setDisableAdminMails(bool $disableAdminMails): self
    {
        $this->disableAdminMails = $disableAdminMails;
        return $this;
    }

    public function isDisableCustomerMails(): bool
    {
        return $this->disableCustomerMails;
    }

    public function setDisableCustomerMails(bool $disableCustomerMails): self
    {
        $this->disableCustomerMails = $disableCustomerMails;
        return $this;
    }

    public function isIncludeFormCopyInCustomerMail(): bool
    {
        return $this->includeFormCopyInCustomerMail;
    }

    public function setIncludeFormCopyInCustomerMail(bool $includeFormCopyInCustomerMail): self
    {
        $this->includeFormCopyInCustomerMail = $includeFormCopyInCustomerMail;
        return $this;
    }

    public function isIncludeFormCopyInAdminMail(): bool
    {
        return $this->includeFormCopyInAdminMail;
    }

    public function setIncludeFormCopyInAdminMail(bool $includeFormCopyInAdminMail): self
    {
        $this->includeFormCopyInAdminMail = $includeFormCopyInAdminMail;
        return $this;
    }

    public function getCustomerSubject(): ?string
    {
        return $this->customerSubject;
    }

    public function setCustomerSubject(?string $customerSubject): self
    {
        $this->customerSubject = $customerSubject;
        return $this;
    }

    public function getCustomerTextBlocks(): array
    {
        return $this->customerTextBlocks ?? [];
    }

    public function setCustomerTextBlocks(array $customerTextBlocks): self
    {
        $this->customerTextBlocks = $customerTextBlocks === [] ? null : $customerTextBlocks;
        return $this;
    }

    public function getMailBranding(): MailBranding
    {
        return MailBranding::fromArray($this->mailBranding ?? []);
    }

    public function setMailBranding(MailBranding $branding): self
    {
        $data = array_filter($branding->toArray(), static fn (mixed $value): bool => $value !== null);
        $this->mailBranding = $data === [] ? null : $data;
        return $this;
    }

    public function getStatusMail(StatusMailType $type): StatusMail
    {
        return StatusMail::fromArray($this->statusMails[$type->value] ?? []);
    }

    public function setStatusMail(StatusMailType $type, StatusMail $mail): self
    {
        $this->statusMails = [
            ...$this->statusMails ?? [],
            $type->value => $mail->toArray(),
        ];
        return $this;
    }

    public function isIncludeReceiptInAdminMail(): bool
    {
        return $this->includeReceiptInAdminMail;
    }

    public function setIncludeReceiptInAdminMail(bool $includeReceiptInAdminMail): self
    {
        $this->includeReceiptInAdminMail = $includeReceiptInAdminMail;
        return $this;
    }

    public function isIncludeReceiptInCustomerMail(): bool
    {
        return $this->includeReceiptInCustomerMail;
    }

    public function setIncludeReceiptInCustomerMail(bool $includeReceiptInCustomerMail): self
    {
        $this->includeReceiptInCustomerMail = $includeReceiptInCustomerMail;
        return $this;
    }

    /**
     * @return array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}>
     */
    public function getReceivers(): array
    {
        return \is_array($this->receivers) ? $this->receivers : [];
    }

    /**
     * @param array<int, array{type: string, email: string, name?: string|null, receiverType?: string, conditions?: array<string, mixed>}>|null $receivers
     */
    public function setReceivers(?array $receivers): self
    {
        $this->receivers = $receivers;
        return $this;
    }

    public function getCustomerEmailToField(): ?string
    {
        return $this->customerEmailToField;
    }

    public function setCustomerEmailToField(?string $customerEmailToField): self
    {
        $this->customerEmailToField = $customerEmailToField;
        return $this;
    }

    public function getPaymentMode(): PaymentMode
    {
        return $this->paymentMode;
    }

    public function setPaymentMode(PaymentMode $paymentMode): self
    {
        $this->paymentMode = $paymentMode;

        return $this;
    }

    public function getPaymentProvider(): ?string
    {
        return $this->paymentProvider;
    }

    public function setPaymentProvider(?string $paymentProvider): self
    {
        $this->paymentProvider = $paymentProvider;
        return $this;
    }

    public function getFixedAmount(): ?string
    {
        return $this->fixedAmount;
    }

    public function setFixedAmount(?string $amount): self
    {
        if ($amount === null || $amount === '') {
            $this->fixedAmount = null;
            return $this;
        }

        $norm = str_replace(',', '.', trim($amount));
        if (! is_numeric($norm)) {
            throw new \InvalidArgumentException('fixedAmount must be numeric');
        }

        $this->fixedAmount = number_format((float) $norm, 2, '.', '');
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
