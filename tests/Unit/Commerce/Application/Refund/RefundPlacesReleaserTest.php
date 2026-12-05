<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundPlacesReleaser;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Submission\Application\Availability\SubmissionReservations;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\FormWizardBundle\Tests\Support\Submission\InMemoryReservations;
use Yiggle\FormWizardBundle\Tests\Support\Submission\RecordingAvailability;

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
     * @return array{0: \Yiggle\FormWizardBundle\Commerce\Domain\Model\Order, 1: string, 2: Refund}
     */
    private function refunded(bool $releasePlaces): array
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $line = $order->getLines()[0];
        $refund = new Refund($order, $payment, 1, 'key', $line->getGrossCents(), [[
            'line' => $line->getPosition(),
            'quantity' => $line->getQuantity(),
            'grossCents' => $line->getGrossCents(),
            'taxCents' => $line->getTaxCents(),
        ]], new \DateTimeImmutable(), $releasePlaces);

        return [$order, 'refund:' . $refund->getId(), $refund];
    }
}
