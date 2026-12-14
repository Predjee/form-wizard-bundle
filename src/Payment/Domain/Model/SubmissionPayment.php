<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * One payment attempt for a submission. A retry or a new attempt is a new row; refunds update the row.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_submission_payment')]
#[ORM\Index(name: 'hive_submission_payment_reference_idx', columns: ['provider_reference'])]
final class SubmissionPayment implements SubmissionPaymentInterface
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'currency', type: 'string', length: 3)]
    private string $currency;

    #[ORM\Column(name: 'provider_reference', type: 'string', length: 255, nullable: true)]
    private ?string $providerReference = null;

    #[ORM\Column(name: 'status', length: 20, enumType: PaymentStatus::class)]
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

    #[ORM\Column(name: 'charged_back_cents', type: 'integer', options: [
        'default' => 0,
    ])]
    private int $chargedBackMinor = 0;

    #[ORM\Column(name: 'charged_back_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $chargedBackAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Submission::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private Submission $submission,
        #[ORM\Column(name: 'amount_cents', type: 'integer')]
        private int $amountMinor,
        string $currency,
        #[ORM\Column(name: 'provider', type: 'string', length: 50)]
        private string $provider,
        ?string $id = null
    ) {
        $this->id = $id ?? Uuid::v7()->toRfc4122();
        $this->currency = strtoupper($currency);
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * The bundle's SubmissionPayment behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(SubmissionPaymentInterface $submissionPayment): self
    {
        return $submissionPayment instanceof self ? $submissionPayment : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $submissionPayment::class));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubmission(): SubmissionInterface
    {
        return $this->submission;
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    public function getAmount(): string
    {
        return Currency::of($this->currency)->toDecimal($this->amountMinor);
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

    /**
     * The provider started the payment under its own reference; the customer pays at the checkout URL, if any.
     */
    public function recordCheckout(string $providerReference, ?string $checkoutUrl = null): static
    {
        $this->providerReference = $providerReference;
        $this->returnUrl = $checkoutUrl;

        return $this;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    /**
     * Applies the `PaymentStatus` transition rules and stamps paid/refunded/charged-back moments.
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
        if ($status === PaymentStatus::ChargedBack) {
            $this->chargedBackAt ??= $at;
        }

        return true;
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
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

    public function getChargedBackMinor(): int
    {
        return $this->chargedBackMinor;
    }

    public function getChargedBackAt(): ?\DateTimeImmutable
    {
        return $this->chargedBackAt;
    }

    /**
     * The bank took money of this paid payment back; the amount only grows, as the provider reports it in total.
     *
     * @return bool whether the payment changed
     */
    public function recordChargeback(int $chargedBackMinor, \DateTimeImmutable $at): bool
    {
        if ($chargedBackMinor <= $this->chargedBackMinor) {
            return false;
        }
        if (! \in_array($this->status, [PaymentStatus::Completed, PaymentStatus::Refunded, PaymentStatus::ChargedBack], true)) {
            throw new \LogicException('Only a paid payment can be charged back.');
        }
        $this->chargedBackMinor = min($chargedBackMinor, $this->amountMinor);
        $this->transitionTo(PaymentStatus::ChargedBack, $at);

        return true;
    }
}
