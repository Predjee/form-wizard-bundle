<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Places of one item a placed submission holds. A held reservation expires with its unpaid submission; a confirmed
 * one stays until it is released for someone else. Only a stored submission can hold places, never a visitor who
 * is still looking, and a hold never lasts longer than {@see self::MAX_HOLD}.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_reservations')]
#[ORM\UniqueConstraint(name: 'fw_reservations_submission_item', columns: ['submission_uuid', 'item_reference'])]
#[ORM\Index(name: 'fw_reservations_item_state', columns: ['item_reference', 'state'])]
class Reservation
{
    public const string MAX_HOLD = '+1 day';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'item_reference', type: 'string', length: ItemReference::MAX_LENGTH)]
    private string $itemReference;

    #[ORM\Column(name: 'quantity', type: 'integer')]
    private int $quantity = 0;

    #[ORM\Column(name: 'state', length: 20, enumType: ReservationState::class)]
    private ReservationState $state = ReservationState::Held;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'released_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $releasedAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: WizardSubmissionInterface::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private WizardSubmissionInterface $submission,
        ItemReference $item,
        int $quantity,
        \DateTimeImmutable $until,
        \DateTimeImmutable $now,
    ) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->itemReference = $item->value;
        $this->createdAt = $now;
        $this->hold($quantity, $until, $now);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubmission(): WizardSubmissionInterface
    {
        return $this->submission;
    }

    public function getItem(): ItemReference
    {
        return new ItemReference($this->itemReference);
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getState(): ReservationState
    {
        return $this->state;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getReleasedAt(): ?\DateTimeImmutable
    {
        return $this->releasedAt;
    }

    /**
     * Holds the places (again) until the moment, for a new payment attempt or after they were released.
     */
    public function hold(int $quantity, \DateTimeImmutable $until, \DateTimeImmutable $now): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('A reservation holds at least one place.');
        }
        if ($until <= $now || $until > $now->modify(self::MAX_HOLD)) {
            throw new \InvalidArgumentException('A reservation is held for at most one day.');
        }

        $this->quantity = $quantity;
        $this->state = ReservationState::Held;
        $this->expiresAt = $until;
        $this->releasedAt = null;
    }

    /**
     * The submission was paid or needed no payment: the places stay taken. A payment that arrives after its places
     * were released takes them back, since the customer paid for them.
     */
    public function confirm(): void
    {
        $this->state = ReservationState::Confirmed;
        $this->expiresAt = null;
        $this->releasedAt = null;
    }

    public function release(\DateTimeImmutable $now): void
    {
        if ($this->state !== ReservationState::Released) {
            $this->state = ReservationState::Released;
            $this->releasedAt = $now;
        }
    }

    /**
     * Whether the places count as taken at the moment.
     */
    public function isActiveAt(\DateTimeImmutable $now): bool
    {
        return $this->state === ReservationState::Confirmed || $this->isWaitingAt($now);
    }

    /**
     * Whether the places are held for a payment that has not expired.
     */
    public function isWaitingAt(\DateTimeImmutable $now): bool
    {
        return $this->state === ReservationState::Held && $this->expiresAt !== null && $this->expiresAt > $now;
    }
}
