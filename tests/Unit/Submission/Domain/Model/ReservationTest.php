<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class ReservationTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-06-01 12:00:00');
    }

    public function testAHeldReservationCountsUntilItExpires(): void
    {
        $reservation = $this->reservation('+30 minutes');

        self::assertTrue($reservation->isActiveAt($this->now->modify('+29 minutes')));
        self::assertTrue($reservation->isWaitingAt($this->now->modify('+29 minutes')));
        self::assertFalse($reservation->isActiveAt($this->now->modify('+30 minutes')));
        self::assertFalse($reservation->isWaitingAt($this->now->modify('+31 minutes')));
    }

    public function testAConfirmedReservationNeverExpires(): void
    {
        $reservation = $this->reservation('+30 minutes');
        $reservation->confirm();

        self::assertSame(ReservationState::Confirmed, $reservation->getState());
        self::assertNull($reservation->getExpiresAt());
        self::assertTrue($reservation->isActiveAt($this->now->modify('+1 year')));
        self::assertFalse($reservation->isWaitingAt($this->now));
    }

    public function testAReleasedReservationNoLongerCounts(): void
    {
        $reservation = $this->reservation('+30 minutes');
        $reservation->confirm();
        $reservation->release($this->now);

        self::assertSame(ReservationState::Released, $reservation->getState());
        self::assertEquals($this->now, $reservation->getReleasedAt());
        self::assertFalse($reservation->isActiveAt($this->now));
    }

    public function testANewPaymentAttemptHoldsReleasedPlacesAgain(): void
    {
        $reservation = $this->reservation('+30 minutes');
        $reservation->release($this->now);
        $later = $this->now->modify('+1 hour');

        $reservation->hold(2, $later->modify('+30 minutes'), $later);

        self::assertSame(ReservationState::Held, $reservation->getState());
        self::assertSame(2, $reservation->getQuantity());
        self::assertNull($reservation->getReleasedAt());
        self::assertTrue($reservation->isActiveAt($later->modify('+10 minutes')));
    }

    public function testAPaymentAfterTheReleaseTakesThePlacesBack(): void
    {
        $reservation = $this->reservation('+30 minutes');
        $reservation->release($this->now);
        $reservation->confirm();

        self::assertTrue($reservation->isActiveAt($this->now->modify('+1 day')));
    }

    public function testAConfirmationWithFewerPlacesLeftKeepsThePlacesOverTheLimit(): void
    {
        $reservation = new Reservation(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'submission'), ItemReference::form('form'), 3, $this->now->modify('+30 minutes'), $this->now);
        $reservation->confirm(1);

        self::assertSame(ReservationState::Confirmed, $reservation->getState());
        self::assertSame(2, $reservation->getOverLimit());

        $reservation->confirm(3);
        self::assertSame(2, $reservation->getOverLimit());

        $reservation->release($this->now);
        self::assertSame(0, $reservation->getOverLimit());
    }

    public function testAConfirmationWithinTheLimitIsNotOverIt(): void
    {
        $reservation = $this->reservation('+30 minutes');
        $reservation->confirm(1);

        self::assertSame(0, $reservation->getOverLimit());
    }

    public function testAHoldLastsAtMostOneDay(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->reservation('+1 day +1 second');
    }

    public function testAHoldMustEndInTheFuture(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->reservation('-1 second');
    }

    public function testAReservationHoldsAtLeastOnePlace(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Reservation(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'submission'), ItemReference::form('form'), 0, $this->now->modify('+30 minutes'), $this->now);
    }

    private function reservation(string $until): Reservation
    {
        return new Reservation(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'submission'), ItemReference::form('form'), 1, $this->now->modify($until), $this->now);
    }
}
