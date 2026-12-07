<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Payment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderMismatch;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\Hive\Commerce\Domain\Event\OrderPaidEvent;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Commerce\Domain\Model\Order;
use Yiggle\Hive\Commerce\Domain\Model\OrderLine;
use Yiggle\Hive\Commerce\Domain\Model\OrderLineKind;
use Yiggle\Hive\Commerce\Domain\Model\OrderState;
use Yiggle\Hive\Commerce\Domain\Model\PaymentStatus;
use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Mail\Application\Message\SendStatusMail;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryOrders;
use Yiggle\Hive\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Kernel\Payment\TestPaymentProvider;
use Yiggle\Hive\Tests\Support\Submission\InMemoryCapacityCounter;
use Yiggle\Hive\Tests\Support\Submission\InMemoryReservations;
use Yiggle\Hive\Tests\Support\Submission\RecordingAvailability;
use Yiggle\Hive\Tests\Unit\Commerce\Domain\Model\PaymentStatusTest;

final class PaymentStatusProcessorTest extends TestCase
{
    private InMemorySubmissionPayments $payments;

    #[\Override]
    protected function setUp(): void
    {
        $this->payments = new InMemorySubmissionPayments();
    }

    #[DataProviderExternal(PaymentStatusTest::class, 'transitions')]
    public function testStatusTransitions(PaymentStatus $from, PaymentStatus $to, bool $allowed): void
    {
        $payment = $this->payment($from);
        $submission = $payment->getSubmission();
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->expects($allowed && $from !== $to ? self::once() : self::never())->method('save')->with($submission);
        $provider = new TestPaymentProvider();
        $provider->status = $to;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = $this->createMock(EventDispatcherInterface::class);
        $bus = $this->createMock(MessageBusInterface::class);
        $completed = $allowed && $from !== PaymentStatus::Completed && $to === PaymentStatus::Completed;
        $events->expects($completed ? self::once() : self::never())->method('dispatch')
            ->with(self::isInstanceOf(WizardSubmissionCompletedEvent::class));
        $bus->expects($completed ? self::once() : self::never())->method('dispatch')
            ->with(self::isInstanceOf(ProcessSubmission::class))
            ->willReturnCallback(static fn (object $message): Envelope => Envelope::wrap($message));

        $processor = new PaymentStatusProcessor($repo, $registry, $events, $bus, $this->payments, new PaymentMailTypes($this->payments));
        $expected = $allowed ? $to : $from;
        self::assertSame($expected, $processor->processByTransactionId('test', 'tr_123'));
        self::assertSame($expected, $payment->getStatus());
        self::assertSame($expected === PaymentStatus::Completed || $from === PaymentStatus::Completed || $from === PaymentStatus::Refunded ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment, $submission->getStatus());
    }

    public function testProviderMismatchDoesNotContactProviderOrChangeSubmission(): void
    {
        $this->payment(PaymentStatus::Completed);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->expects(self::never())->method('save');
        $registry = $this->createMock(PaymentProviderRegistryInterface::class);
        $registry->expects(self::never())->method('get');
        $processor = new PaymentStatusProcessor($repo, $registry, $this->createStub(EventDispatcherInterface::class), $this->createStub(MessageBusInterface::class), $this->payments, new PaymentMailTypes($this->payments));

        $this->expectException(PaymentProviderMismatch::class);
        $processor->processByTransactionId('other', 'tr_123');
    }

    public function testProviderFailurePreservesStatusAndPropagatesException(): void
    {
        $payment = $this->payment(PaymentStatus::Completed);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->expects(self::never())->method('save');
        $provider = new TestPaymentProvider();
        $provider->failFetch = true;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $processor = new PaymentStatusProcessor($repo, $registry, $this->createStub(EventDispatcherInterface::class), $this->createStub(MessageBusInterface::class), $this->payments, new PaymentMailTypes($this->payments));

        try {
            $processor->processByTransactionId('test', 'tr_123');
            self::fail('Expected a provider exception.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Test provider outage.', $exception->getMessage());
            self::assertSame(PaymentStatus::Completed, $payment->getStatus());
        }
    }

    public function testDuplicateCompletedNotificationsDoNotQueueProcessingAgain(): void
    {
        $this->payment(PaymentStatus::Pending);
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->expects(self::once())->method('save');
        $provider = new TestPaymentProvider();
        $provider->status = PaymentStatus::Completed;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::once())->method('dispatch');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturn(new Envelope(new ProcessSubmission('sub-123')));
        $processor = new PaymentStatusProcessor($repo, $registry, $events, $bus, $this->payments, new PaymentMailTypes($this->payments));

        $processor->processByTransactionId('test', 'tr_123');
        $processor->processByTransactionId('test', 'tr_123');
    }

    public function testConcurrentRequestThatLosesTheClaimLeavesFollowUpsToTheWinner(): void
    {
        $payment = $this->payment(PaymentStatus::Pending);
        $this->payments->claimedElsewhere[] = $payment;
        $repo = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repo->expects(self::never())->method('save');
        $provider = new TestPaymentProvider();
        $provider->status = PaymentStatus::Completed;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::never())->method('dispatch');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $processor = new PaymentStatusProcessor($repo, $registry, $events, $bus, $this->payments, new PaymentMailTypes($this->payments));

        self::assertSame(PaymentStatus::Completed, $processor->processByTransactionId('test', 'tr_123'));
        self::assertSame(PaymentStatus::Pending, $payment->getStatus());
    }

    #[DataProvider('failedTransitions')]
    public function testFailedPaymentQueuesTheFailedMailOnce(PaymentStatus $from, PaymentStatus $to, bool $enabled, bool $expectMail): void
    {
        $payment = $this->payment($from);
        $submission = $payment->getSubmission();
        $submission->getForm()->setMailSettings($submission->getForm()->getMailSettings()->withStatusMail(StatusMailType::PaymentFailed, new StatusMail($enabled)));
        $repo = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $provider = new TestPaymentProvider();
        $provider->status = $to;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $sent = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$sent): Envelope {
            $sent[] = $message;

            return Envelope::wrap($message);
        });

        new PaymentStatusProcessor($repo, $registry, $this->createStub(EventDispatcherInterface::class), $bus, $this->payments, new PaymentMailTypes($this->payments))->processByTransactionId('test', 'tr_123');

        $mails = array_values(array_filter($sent, static fn (object $message): bool => $message instanceof SendStatusMail));
        self::assertCount($expectMail ? 1 : 0, $mails);
        if ($expectMail) {
            self::assertSame('payment_failed', $mails[0]->type);
            self::assertSame('sub-123', $mails[0]->submissionUuid);
        }
    }

    /**
     * @return iterable<string, array{PaymentStatus, PaymentStatus, bool, bool}>
     */
    public static function failedTransitions(): iterable
    {
        yield 'cancelled' => [PaymentStatus::Open, PaymentStatus::Cancelled, true, true];
        yield 'expired' => [PaymentStatus::Pending, PaymentStatus::Expired, true, true];
        yield 'switched off' => [PaymentStatus::Open, PaymentStatus::Failed, false, false];
        yield 'already failed' => [PaymentStatus::Failed, PaymentStatus::Cancelled, true, false];
        yield 'paid' => [PaymentStatus::Open, PaymentStatus::Completed, true, false];
    }

    public function testCompletedPaymentPaysTheOrderAndAnnouncesItOnce(): void
    {
        $payment = $this->payment(PaymentStatus::Open);
        $orders = new InMemoryOrders();
        $order = new Order($payment->getSubmission(), 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1000, true, 1000, 0, 1000)], new \DateTimeImmutable());
        $orders->add($order);
        $provider = new TestPaymentProvider();
        $provider->status = PaymentStatus::Completed;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $events = new EventDispatcher();
        $paid = [];
        $events->addListener(OrderPaidEvent::class, static function (OrderPaidEvent $event) use (&$paid): void {
            $paid[] = $event->order;
        });
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => Envelope::wrap($message));
        $processor = new PaymentStatusProcessor($this->createStub(WizardSubmissionRepositoryInterface::class), $registry, $events, $bus, $this->payments, new PaymentMailTypes($this->payments), orders: $orders);

        $processor->processByTransactionId('test', 'tr_123');
        $processor->processByTransactionId('test', 'tr_123');

        self::assertSame(OrderState::Paid, $order->getState());
        self::assertSame([$order], $paid);
    }

    public function testFailedLatestAttemptCancelsTheOrder(): void
    {
        $payment = $this->payment(PaymentStatus::Open);
        $orders = new InMemoryOrders();
        $order = new Order($payment->getSubmission(), 'EUR', [new OrderLine(0, OrderLineKind::Item, 'Ticket', 1, 1000, true, 1000, 0, 1000)], new \DateTimeImmutable());
        $orders->add($order);
        $provider = new TestPaymentProvider();
        $provider->status = PaymentStatus::Failed;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $processor = new PaymentStatusProcessor($this->createStub(WizardSubmissionRepositoryInterface::class), $registry, new EventDispatcher(), $this->createStub(MessageBusInterface::class), $this->payments, new PaymentMailTypes($this->payments), orders: $orders);

        $processor->processByTransactionId('test', 'tr_123');

        self::assertSame(OrderState::Cancelled, $order->getState());
    }

    #[DataProvider('reservationOutcomes')]
    public function testTheLatestAttemptConfirmsOrReleasesThePlaces(PaymentStatus $to, ?string $expected): void
    {
        $this->payment(PaymentStatus::Open);
        $provider = new TestPaymentProvider();
        $provider->status = $to;
        $registry = $this->createStub(PaymentProviderRegistryInterface::class);
        $registry->method('get')->willReturn($provider);
        $availability = new RecordingAvailability();
        $reservations = new SubmissionReservations(new CapacityService(new InMemoryCapacityCounter()), new InMemoryReservations(), [$availability]);
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $processor = new PaymentStatusProcessor($this->createStub(WizardSubmissionRepositoryInterface::class), $registry, new EventDispatcher(), $bus, $this->payments, new PaymentMailTypes($this->payments), reservations: $reservations);

        $processor->processByTransactionId('test', 'tr_123');

        self::assertSame($expected === null ? [] : [$expected . ' sub-123'], $availability->calls);
    }

    /**
     * @return iterable<string, array{PaymentStatus, string|null}>
     */
    public static function reservationOutcomes(): iterable
    {
        yield 'paid' => [PaymentStatus::Completed, 'confirm'];
        yield 'failed' => [PaymentStatus::Failed, 'release'];
        yield 'expired' => [PaymentStatus::Expired, 'release'];
        yield 'cancelled' => [PaymentStatus::Cancelled, 'release'];
        yield 'still open' => [PaymentStatus::Pending, null];
    }

    private function payment(PaymentStatus $status): SubmissionPayment
    {
        $submission = new WizardSubmission('sub-123');
        $submission->setForm(new WizardForm('wizard-123'));
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->setProviderReference('tr_123');
        $this->payments->add($payment);
        if ($status === PaymentStatus::Refunded) {
            $payment->transitionTo(PaymentStatus::Completed);
        }
        $payment->transitionTo($status);
        $submission->setStatus(\in_array($status, [PaymentStatus::Completed, PaymentStatus::Refunded], true) ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment);

        return $payment;
    }
}
