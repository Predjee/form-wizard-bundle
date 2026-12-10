<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Application\Refund\RefundPlacesReleaser;
use Yiggle\Hive\Ordering\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Tests\Support\Ordering\RefundFixtures;
use Yiggle\Hive\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\Hive\Tests\Support\Submission\InMemoryReservations;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;

final class RefundPlacesReleaserTest extends TestCase
{
    public function testARefundThatWasAskedToReleaseThePlacesGivesThemBack(): void
    {
        $availability = new RecordingAvailability();

        $this->releaser($availability)(new OrderRefundedEvent(...$this->refunded(releasePlaces: true)));

        self::assertCount(1, $availability->calls);
        self::assertStringStartsWith('release ', $availability->calls[0]);
    }

    public function testARefundKeepsThePlacesUnlessAsked(): void
    {
        $availability = new RecordingAvailability();

        $this->releaser($availability)(new OrderRefundedEvent(...$this->refunded(releasePlaces: false)));
        [$order] = RefundFixtures::paidOrder();
        $this->releaser($availability)(new OrderRefundedEvent($order, 'provider'));

        self::assertSame([], $availability->calls);
    }

    private function releaser(RecordingAvailability $availability): RefundPlacesReleaser
    {
        return new RefundPlacesReleaser(new SubmissionReservations(new CapacityService(new InMemoryCapacityCounter()), new InMemoryReservations(), [$availability]));
    }

    /**
     * @return array{0: \Yiggle\Hive\Ordering\Domain\Model\Order, 1: string, 2: Refund}
     */
    private function refunded(bool $releasePlaces): array
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $line = $order->getLines()[0];
        $refund = new Refund($order, $payment, 1, 'key', $line->getGrossMinor(), [[
            'line' => $line->getPosition(),
            'quantity' => $line->getQuantity(),
            'grossMinor' => $line->getGrossMinor(),
            'taxMinor' => $line->getTaxMinor(),
        ]], new \DateTimeImmutable(), $releasePlaces);

        return [$order, 'refund:' . $refund->getId(), $refund];
    }
}
