<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Application;

use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Application\PaymentInitiator;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\Hive\Tests\Support\Submission\InMemoryReservations;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;

/**
 * A payment attempt holds the submission's places again, and gives them back when it cannot start.
 */
final class PaymentInitiatorReservationsTest extends TestCase
{
    public function testAStartedPaymentHoldsThePlacesAgain(): void
    {
        $availability = new RecordingAvailability();
        [$form, $submission] = $this->placed();

        $this->initiator(new TestPaymentProvider(), $availability, $form)->startPayment($form, $submission);

        self::assertCount(1, $availability->calls);
        self::assertStringStartsWith('reserve form:form 1 sub', $availability->calls[0]);
    }

    public function testAPaymentThatCannotStartReleasesThePlaces(): void
    {
        $availability = new RecordingAvailability();
        $provider = new TestPaymentProvider();
        $provider->failStart = true;
        [$form, $submission] = $this->placed();

        try {
            $this->initiator($provider, $availability, $form)->startPayment($form, $submission);
            self::fail('The payment should not start.');
        } catch (\RuntimeException) {
        }

        self::assertSame('release sub', end($availability->calls));
    }

    /**
     * @return array{Form, Submission}
     */
    private function placed(): array
    {
        $form = new Form('form');
        $form->changeAvailability(new AvailabilitySettings(maxRegistrations: 10));
        $submission = new Submission($form, 'sub');
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $submission->price(1000, 'EUR');
        $submission->awaitPayment();

        return [$form, $submission];
    }

    private function initiator(TestPaymentProvider $provider, RecordingAvailability $availability, Form $form): PaymentInitiator
    {
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $capacity = new CapacityService(new InMemoryCapacityCounter());

        return new PaymentInitiator(
            $registry,
            $this->createStub(SubmissionRepositoryInterface::class),
            new EventDispatcher(),
            $bus,
            InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Online, 'test')),
            new InMemorySubmissionPayments(),
            $capacity,
            reservations: new SubmissionReservations($capacity, new InMemoryReservations(), [$availability]),
        );
    }
}
