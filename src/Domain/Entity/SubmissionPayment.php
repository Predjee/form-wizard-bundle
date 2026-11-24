<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * One payment attempt for a submission. A retry or a new attempt is a new row; refunds update the row.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_submission_payment')]
#[ORM\Index(name: 'fw_submission_payment_reference_idx', columns: ['provider_reference'])]
class SubmissionPayment
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 3)]
    private string $currency;

    #[ORM\Column(name: 'provider_reference', type: 'string', length: 255, nullable: true)]
    private ?string $providerReference = null;

    #[ORM\Column(length: 20, enumType: PaymentStatus::class)]
    private PaymentStatus $status = PaymentStatus::Open;

    #[ORM\Column(name: 'return_url', type: 'string', length: 2048, nullable: true)]
    private ?string $returnUrl = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'paid_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(name: 'refunded_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: WizardSubmissionInterface::class, inversedBy: 'payments')]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private WizardSubmissionInterface $submission,
        #[ORM\Column(name: 'amount_cents', type: 'integer')]
        private int $amountCents,
        string $currency,
        #[ORM\Column(type: 'string', length: 50)]
        private string $provider,
        ?string $id = null
    ) {
        $this->id = $id ?? Uuid::v7()->toRfc4122();
        $this->currency = strtoupper($currency);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubmission(): WizardSubmissionInterface
    {
        return $this->submission;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getAmount(): string
    {
        return number_format($this->amountCents / 100, 2, '.', '');
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getProviderReference(): ?string
    {
        return $this->providerReference;
    }

    public function setProviderReference(?string $providerReference): static
    {
        $this->providerReference = $providerReference;

        return $this;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    /**
     * Applies the `PaymentStatus` transition rules and stamps paid/refunded moments.
     *
     * @return bool whether the status changed
     */
    public function transitionTo(PaymentStatus $status, ?\DateTimeImmutable $at = null): bool
    {
        if ($status === $this->status || ! $this->status->canTransitionTo($status)) {
            return false;
        }

        $at ??= new \DateTimeImmutable();
        $this->status = $status;
        if ($status === PaymentStatus::Completed) {
            $this->paidAt ??= $at;
        }
        if ($status === PaymentStatus::Refunded) {
            $this->refundedAt ??= $at;
        }

        return true;
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
    }

    public function setReturnUrl(?string $returnUrl): static
    {
        $this->returnUrl = $returnUrl;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function markStarted(?\DateTimeImmutable $at = null): static
    {
        $this->startedAt = $at ?? new \DateTimeImmutable();

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }
}
