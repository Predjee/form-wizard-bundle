<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Payment;

use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Application\Payment\WizardPaymentInitiator;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\Hive\Tests\Support\Submission\InMemoryReservations;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;

/**
 * A payment attempt holds the submission's places again, and gives them back when it cannot start (FW-991).
 */
final class WizardPaymentInitiatorReservationsTest extends TestCase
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
     * @return array{WizardForm, WizardSubmission}
     */
    private function placed(): array
    {
        $form = new WizardForm('form');
        $form->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 10));
        $submission = new WizardSubmission('sub')->setForm($form)->setStatus(SubmissionStatus::AwaitingPayment)->setData([]);
        $submission->setTotalAmountCents(1000);

        return [$form, $submission];
    }

    private function initiator(TestPaymentProvider $provider, RecordingAvailability $availability, WizardForm $form): WizardPaymentInitiator
    {
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $capacity = new CapacityService(new InMemoryCapacityCounter());

        return new WizardPaymentInitiator(
            $registry,
            $this->createStub(WizardSubmissionRepositoryInterface::class),
            new EventDispatcher(),
            $bus,
            InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Required, 'test')),
            new InMemorySubmissionPayments(),
            $capacity,
            reservations: new SubmissionReservations($capacity, new InMemoryReservations(), [$availability]),
        );
    }
}
