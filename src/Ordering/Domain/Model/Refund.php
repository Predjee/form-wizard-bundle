<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * Money sent back to the customer for some or all of an order's lines. The amount and the lines are worked out by
 * the bundle from the stored order lines when the refund is asked for, and never change; only the provider's status
 * follows. The idempotency key ties a repeated request to the refund it already made.
 *
 * @phpstan-import-type RefundLine from RefundInterface
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_refunds')]
#[ORM\UniqueConstraint(name: 'hive_refunds_order_key', columns: ['order_id', 'idempotency_key'])]
#[ORM\UniqueConstraint(name: 'hive_refunds_order_sequence', columns: ['order_id', 'sequence'])]
final class Refund implements RefundInterface
{
    /**
     * The idempotency key prefix of a refund made at the payment provider itself, outside the admin.
     */
    public const string PROVIDER_KEY_PREFIX = 'provider:';

    private const string CREDIT_NOTE_KEY_PREFIX = 'refund:';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'currency', type: 'string', length: 3)]
    private string $currency;

    #[ORM\Column(name: 'status', length: 20, enumType: RefundStatus::class)]
    private RefundStatus $status = RefundStatus::Pending;

    #[ORM\Column(name: 'provider_reference', type: 'string', length: 255, nullable: true)]
    private ?string $providerReference = null;

    #[ORM\Column(name: 'settled_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $settledAt = null;

    /**
     * @param list<RefundLine> $lines
     *
     * @internal refunds are made by the bundle's refund service
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Order::class)]
        #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Order $order,
        #[ORM\ManyToOne(targetEntity: SubmissionPayment::class)]
        #[ORM\JoinColumn(name: 'payment_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private SubmissionPayment $payment,
        #[ORM\Column(name: 'sequence', type: 'integer')]
        private int $sequence,
        #[ORM\Column(name: 'idempotency_key', type: 'string', length: 64)]
        private string $idempotencyKey,
        #[ORM\Column(name: 'amount_cents', type: 'integer')]
        private int $amountMinor,
        #[ORM\Column(name: 'line_items', type: 'json')]
        private array $lines,
        #[ORM\Column(name: 'requested_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $requestedAt,
        #[ORM\Column(name: 'releases_places', type: 'boolean', options: [
            'default' => false,
        ])]
        private bool $releasesPlaces = false,
    ) {
        if ($amountMinor <= 0) {
            throw new \InvalidArgumentException('A refund needs a positive amount.');
        }
        if ($sequence < 1) {
            throw new \InvalidArgumentException('A refund sequence starts at one.');
        }
        if ($lines !== [] && array_sum(array_column($lines, 'grossMinor')) !== $amountMinor) {
            throw new \InvalidArgumentException('The refund lines must add up to the refund amount.');
        }
        if ($lines === [] && ($order->keeps($payment) || $amountMinor !== $payment->getAmountMinor())) {
            throw new \InvalidArgumentException('A refund without lines sends back an extra payment in full.');
        }
        $this->id = Uuid::v7()->toRfc4122();
        $this->currency = $order->getCurrency();
    }

    /**
     * Sends back in full a payment the order does not keep, such as a second payment or one made after the
     * registration was cancelled. It refunds no order lines, so the order and the payment it keeps stay as they are.
     *
     * @internal refunds are made by the bundle's refund service
     */
    public static function ofExtraPayment(Order $order, SubmissionPayment $payment, int $sequence, string $idempotencyKey, \DateTimeImmutable $requestedAt): self
    {
        return new self($order, $payment, $sequence, $idempotencyKey, $payment->getAmountMinor(), [], $requestedAt);
    }

    /**
     * The bundle's Refund behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(RefundInterface $refund): self
    {
        return $refund instanceof self ? $refund : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $refund::class));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    /**
     * The issue key of the credit note that documents this refund.
     */
    public function creditNoteKey(): string
    {
        return self::CREDIT_NOTE_KEY_PREFIX . $this->id;
    }

    public function getPayment(): SubmissionPayment
    {
        return $this->payment;
    }

    /**
     * The refund's number within its order: 1 for the first refund, 2 for the second.
     */
    public function getSequence(): int
    {
        return $this->sequence;
    }

    public function getIdempotencyKey(): string
    {
        return $this->idempotencyKey;
    }

    /**
     * Whether the refund was made at the payment provider itself, outside the admin.
     */
    public function isMadeAtProvider(): bool
    {
        return str_starts_with($this->idempotencyKey, self::PROVIDER_KEY_PREFIX);
    }

    public function getAmount(): Money
    {
        return new Money($this->amountMinor, $this->currency);
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    /**
     * Whether the refund sends back a payment the order does not keep, instead of some of the order's lines.
     */
    public function isOfExtraPayment(): bool
    {
        return $this->lines === [];
    }

    /**
     * The refunded quantity and amounts per order line id.
     *
     * @return list<RefundLine>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * The refunded quantity per order line id.
     *
     * @return array<int, int>
     */
    public function getQuantities(): array
    {
        $quantities = [];
        foreach ($this->lines as $line) {
            $quantities[$line['line']] = ($quantities[$line['line']] ?? 0) + $line['quantity'];
        }

        return $quantities;
    }

    /**
     * Whether the places the submission holds go to someone else once the refund is made.
     */
    public function releasesPlaces(): bool
    {
        return $this->releasesPlaces;
    }

    public function getStatus(): RefundStatus
    {
        return $this->status;
    }

    public function getProviderReference(): ?string
    {
        return $this->providerReference;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getSettledAt(): ?\DateTimeImmutable
    {
        return $this->settledAt;
    }

    /**
     * Records the provider's answer. A final status never changes again.
     *
     * @return bool whether the status changed
     *
     * @internal driven by the bundle's refund service
     */
    public function follow(RefundStatus $status, ?string $providerReference, \DateTimeImmutable $at): bool
    {
        if ($providerReference !== null && $providerReference !== '') {
            $this->providerReference ??= $providerReference;
        }
        if ($this->status->isFinal() || $status === $this->status) {
            return false;
        }
        $this->status = $status;
        $this->settledAt = $at;

        return true;
    }
}
