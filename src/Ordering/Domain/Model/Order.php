<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Domain\Money\Money;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * The money side of one placed submission: the lines the customer agreed to, stored once and never
 * recalculated. The order follows the payment; the submission's own status stays independent.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_orders')]
final class Order implements OrderInterface
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'currency', type: 'string', length: 3)]
    private string $currency;

    #[ORM\Column(name: 'total_cents', type: 'integer')]
    private int $totalMinor;

    #[ORM\Column(name: 'state', length: 20, enumType: OrderState::class)]
    private OrderState $state = OrderState::Placed;

    #[ORM\Column(name: 'paid_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(name: 'cancelled_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(name: 'refunded_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(name: 'charged_back_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $chargedBackAt = null;

    #[ORM\Column(name: 'paid_by_payment_id', type: 'string', length: 36, nullable: true)]
    private ?string $paidByPaymentId = null;

    #[ORM\Column(name: 'invoice_owed', type: 'boolean', options: [
        'default' => false,
    ])]
    private bool $invoiceOwed = false;

    /**
     * @var Collection<int, OrderLine>
     */
    #[ORM\OneToMany(targetEntity: OrderLine::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy([
        'position' => 'ASC',
        'id' => 'ASC',
    ])]
    private Collection $lines;

    /**
     * @param non-empty-list<OrderLine> $lines
     *
     * @internal orders are placed by the bundle together with their submission
     */
    public function __construct(
        #[ORM\OneToOne(targetEntity: Submission::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', unique: true, nullable: false, onDelete: 'CASCADE')]
        private Submission $submission,
        string $currency,
        array $lines,
        #[ORM\Column(name: 'placed_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $placedAt,
        ?string $id = null,
        #[ORM\Embedded(class: CustomerTaxProfile::class, columnPrefix: 'customer_')]
        private CustomerTaxProfile $customer = new CustomerTaxProfile(),
        #[ORM\Embedded(class: BillingDetails::class, columnPrefix: 'billing_')]
        private BillingDetails $billing = new BillingDetails(),
    ) {
        $this->id = $id ?? Uuid::v7()->toRfc4122();
        $this->currency = new Money(0, $currency)->currency;
        $this->lines = new ArrayCollection();
        $this->totalMinor = 0;
        foreach ($lines as $line) {
            $line->attachTo($this);
            $this->lines->add($line);
            $this->totalMinor += $line->getGrossMinor();
        }
        if ($this->totalMinor < 0) {
            throw new \InvalidArgumentException('An order total cannot be negative.');
        }
    }

    /**
     * The bundle's Order behind the interface it hands out; only the bundle implements the interface.
     */
    public static function of(OrderInterface $order): self
    {
        return $order instanceof self ? $order : throw new \LogicException(\sprintf('Expected a %s, got %s.', self::class, $order::class));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubmission(): SubmissionInterface
    {
        return $this->submission;
    }

    /**
     * The customer's country and business details the VAT of the lines was decided on.
     */
    public function getCustomer(): CustomerTaxProfile
    {
        return $this->customer;
    }

    /**
     * The name, address and reference the invoice is made out to.
     */
    public function getBilling(): BillingDetails
    {
        return $this->billing;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    /**
     * The sum of the lines' gross amounts.
     */
    public function getTotal(): Money
    {
        return new Money($this->totalMinor, $this->currency);
    }

    public function getState(): OrderState
    {
        return $this->state;
    }

    public function getPlacedAt(): \DateTimeImmutable
    {
        return $this->placedAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    /**
     * When the order last moved to partially refunded or refunded.
     */
    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getChargedBackAt(): ?\DateTimeImmutable
    {
        return $this->chargedBackAt;
    }

    /**
     * @return list<OrderLine> in receipt order
     */
    public function getLines(): array
    {
        return array_values($this->lines->toArray());
    }

    /**
     * Whether the order was paid on a form that sends invoices, so it is owed one even while it cannot be issued yet.
     */
    public function owesInvoice(): bool
    {
        return $this->invoiceOwed;
    }

    /**
     * Records that the payment of this order is owed an invoice, before it is issued.
     *
     * @return bool whether this changed the order
     *
     * @internal driven by the bundle's invoicing
     */
    public function oweInvoice(): bool
    {
        if (! $this->state->hasBeenPaid()) {
            throw new \DomainException(\sprintf('Order %s is %s and is owed no invoice.', $this->id, $this->state->value));
        }
        if ($this->invoiceOwed) {
            return false;
        }
        $this->invoiceOwed = true;

        return true;
    }

    /**
     * Whether this attempt's money is the money the order keeps: the attempt that paid it.
     */
    public function keeps(SubmissionPaymentInterface $payment): bool
    {
        return $this->paidByPaymentId !== null && $this->paidByPaymentId === $payment->getId();
    }

    /**
     * A completed attempt pays the order, also after an earlier attempt cancelled it: the customer may retry. It does
     * not pay an order that is paid already or whose registration was cancelled; that money is extra and the order
     * does not keep it. A failed, expired or cancelled latest attempt cancels an order that is not paid. A chargeback
     * of the kept payment ends the order, also a partially or fully refunded one.
     *
     * @return bool whether the state changed
     *
     * @internal driven by the bundle's payment processing
     */
    public function followPayment(SubmissionPaymentInterface $payment, bool $latestAttempt, \DateTimeImmutable $at): bool
    {
        $status = $payment->getStatus();
        if ($status === PaymentStatus::ChargedBack && $this->keeps($payment) && $this->state->hasBeenPaid()) {
            $this->state = OrderState::ChargedBack;
            $this->chargedBackAt = $at;

            return true;
        }

        $payable = \in_array($this->state, [OrderState::Placed, OrderState::Cancelled], true)
            && $this->submission->getStatus() !== SubmissionStatus::Cancelled;
        if ($status === PaymentStatus::Completed && $payable) {
            $this->state = OrderState::Paid;
            $this->paidAt = $at;
            $this->paidByPaymentId = $payment->getId();

            return true;
        }

        $failed = \in_array($status, [PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Cancelled], true);
        if ($failed && $latestAttempt && $this->state === OrderState::Placed) {
            $this->state = OrderState::Cancelled;
            $this->cancelledAt = $at;

            return true;
        }

        return false;
    }

    /**
     * Whether money paid outside the site can be received on this day: not before the day the order was placed and
     * not after today.
     */
    public function canReceivePaymentOn(\DateTimeImmutable $day, \DateTimeImmutable $now): bool
    {
        $date = $day->format('Y-m-d');

        return $date >= $this->placedAt->format('Y-m-d') && $date <= $now->format('Y-m-d');
    }

    /**
     * Money paid in cash or by transfer, as an editor received it, pays a placed order. Today keeps the current time;
     * an earlier day never puts the payment before the order.
     *
     * @return bool whether the state changed; false when the order is paid already
     *
     * @internal driven by the bundle's offline payments
     */
    public function receivePayment(\DateTimeImmutable $day, \DateTimeImmutable $now): bool
    {
        if ($this->state === OrderState::Paid) {
            return false;
        }
        if ($this->state !== OrderState::Placed) {
            throw new \DomainException(\sprintf('Order %s is %s and cannot be paid.', $this->id, $this->state->value));
        }
        if (! $this->canReceivePaymentOn($day, $now)) {
            throw new \DomainException(\sprintf('Order %s cannot be paid on %s.', $this->id, $day->format('Y-m-d')));
        }

        $this->state = OrderState::Paid;
        $this->paidAt = $day->format('Y-m-d') === $now->format('Y-m-d')
            ? $now
            : max($this->placedAt, $day->setTime(0, 0));

        return true;
    }

    /**
     * Takes back a payment received by hand, for an order that was marked as paid by mistake.
     *
     * @return bool whether the state changed; false when the order is not paid
     *
     * @internal driven by the bundle's offline payments
     */
    public function undoReceivedPayment(): bool
    {
        if ($this->state === OrderState::Placed) {
            return false;
        }
        if ($this->state !== OrderState::Paid) {
            throw new \DomainException(\sprintf('Order %s is %s; its payment cannot be taken back.', $this->id, $this->state->value));
        }

        $this->state = OrderState::Placed;
        $this->paidAt = null;
        $this->paidByPaymentId = null;

        return true;
    }

    /**
     * A paid order is partially refunded once some of its money went back, and refunded once all of it did.
     *
     * @return bool whether the state changed
     *
     * @internal driven by the bundle's refund service
     */
    public function followRefunds(int $refundedMinor, \DateTimeImmutable $at): bool
    {
        if (! \in_array($this->state, [OrderState::Paid, OrderState::PartiallyRefunded], true) || $refundedMinor <= 0) {
            return false;
        }
        $state = $refundedMinor >= $this->totalMinor ? OrderState::Refunded : OrderState::PartiallyRefunded;
        if ($state === $this->state) {
            return false;
        }
        $this->state = $state;
        $this->refundedAt = $at;

        return true;
    }
}
