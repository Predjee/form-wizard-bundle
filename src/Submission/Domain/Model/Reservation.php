<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Places of one item a placed submission holds. A held reservation expires with its unpaid submission; a confirmed
 * one stays until it is released for someone else. Only a stored submission can hold places, never a visitor who
 * is still looking, and a hold never lasts longer than {@see self::MAX_HOLD}. A payment that completes after its hold
 * lapsed still takes its places, and the places it takes beyond the limit are kept as over the limit.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_reservations')]
#[ORM\UniqueConstraint(name: 'hive_reservations_submission_item', columns: ['submission_uuid', 'item_reference'])]
#[ORM\Index(name: 'hive_reservations_item_state', columns: ['item_reference', 'state'])]
final class Reservation
{
    public const string MAX_HOLD = '+1 day';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(name: 'item_reference', type: 'string', length: ItemReference::MAX_LENGTH)]
    private string $itemReference;

    #[ORM\Column(name: 'quantity', type: 'integer')]
    private int $quantity;

    #[ORM\Column(name: 'state', length: 20, enumType: ReservationState::class)]
    private ReservationState $state;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'released_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $releasedAt;

    #[ORM\Column(name: 'over_limit', type: 'integer', options: [
        'default' => 0,
    ])]
    private int $overLimit = 0;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Submission::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private Submission $submission,
        ItemReference $item,
        int $quantity,
        \DateTimeImmutable $until,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->itemReference = $item->value;
        $this->hold($quantity, $until, $this->createdAt);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSubmission(): SubmissionInterface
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
     * Places this reservation takes beyond the item's limit, because its payment completed after the hold lapsed.
     */
    public function getOverLimit(): int
    {
        return $this->state === ReservationState::Confirmed ? $this->overLimit : 0;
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
        $this->overLimit = 0;
    }

    /**
     * The submission was paid or needed no payment: the places stay taken. A payment that arrives after its places
     * were released or its hold expired takes them back, since the customer paid for them, also when fewer are left.
     *
     * @param int|null $placesLeft places left for this reservation besides the others, null when the item has no limit
     */
    public function confirm(?int $placesLeft = null): void
    {
        if ($this->state === ReservationState::Confirmed) {
            return;
        }

        $this->state = ReservationState::Confirmed;
        $this->expiresAt = null;
        $this->releasedAt = null;
        $this->overLimit = $placesLeft === null ? 0 : max(0, $this->quantity - $placesLeft);
    }

    public function release(\DateTimeImmutable $now): void
    {
        if ($this->state !== ReservationState::Released) {
            $this->state = ReservationState::Released;
            $this->releasedAt = $now;
            $this->overLimit = 0;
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
