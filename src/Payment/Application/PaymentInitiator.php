<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Discount\Application\DiscountCodeHolds;
use Yiggle\Hive\Discount\Application\DiscountCodeTaken;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Payment\Domain\Event\PaymentFailedEvent;
use Yiggle\Hive\Payment\Domain\Event\PaymentInitiatedEvent;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * @internal Responsible for initiating payment flows. This class is an internal
 *           orchestration service and not part of the public API.
 */
final readonly class PaymentInitiator implements PaymentInitiatorInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $providers,
        private SubmissionRepositoryInterface $submissions,
        private EventDispatcherInterface $eventDispatcher,
        private MessageBusInterface $bus,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private SubmissionPaymentRepositoryInterface $payments,
        private ?CapacityService $capacity = null,
        private ?DiscountCodeHolds $discountHolds = null,
        private ?SubmissionReservations $reservations = null,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * Starts a new payment attempt; every call (also a retry) creates a new `SubmissionPayment`.
     * On failure the attempt is marked failed, `PaymentFailedEvent` is dispatched and the error rethrown.
     *
     * @throws \RuntimeException when payment initiation fails.
     */
    public function startPayment(FormInterface $wizard, SubmissionInterface $submission): string
    {
        $alias = $this->paymentSettings->settingsFor($wizard)->getPaymentProvider();
        if (! $alias) {
            throw new \RuntimeException('Wizard has no payment provider configured.');
        }
        if ($submission->getStatus()->isFinal()) {
            throw new \RuntimeException('The submission is already completed or cancelled.');
        }

        $payment = null;
        try {
            $provider = $this->providers->get($alias);

            // The place is reserved before the payment starts, outside the lock so the provider call never holds it.
            $reserve = fn (): SubmissionPaymentInterface => $this->reserve($wizard, $submission, $alias);
            $payment = $this->capacity?->guard($wizard, $submission->getData(), $reserve, $submission->getUuid()) ?? $reserve();

            $paymentUrl = $provider->startPayment($payment);
            if (! is_string($paymentUrl) || trim($paymentUrl) === '') {
                throw new \RuntimeException(sprintf('Payment provider "%s" returned an empty paymentUrl.', $alias));
            }
        } catch (\Throwable $exception) {
            if ($payment instanceof SubmissionPayment) {
                $payment->transitionTo(PaymentStatus::Failed);
                $this->submissions->save($submission);
            }
            if (! $exception instanceof DiscountCodeTaken) {
                $this->discountHolds?->release($submission->getData());
            }
            // A refusal under the capacity lock rolled back and held nothing new.
            if (! $exception instanceof CapacityExceeded) {
                $this->reservations?->release($submission);
            }
            $this->eventDispatcher->dispatch(new PaymentFailedEvent($wizard, $submission, $exception, $payment instanceof SubmissionPayment ? $payment : null));

            throw $exception;
        }

        $this->submissions->save($submission);

        $this->eventDispatcher->dispatch(new PaymentInitiatedEvent($wizard, $submission, $paymentUrl, $payment));

        $this->scheduleReminder($wizard, $submission);

        return $paymentUrl;
    }

    private function reserve(FormInterface $wizard, SubmissionInterface $submission, string $alias): SubmissionPaymentInterface
    {
        $this->discountHolds?->renew($submission->getData());
        $payment = new SubmissionPayment(Submission::of($submission), $submission->getTotalAmountMinor() ?? 0, $submission->getCurrency(), $alias);
        $now = $this->clock->now();
        $payment->markStarted($now);
        $this->payments->add($payment);
        // The new attempt restarts the capacity hold; see DoctrineCapacityCounter.
        $submission->startHold($now);
        $submission->awaitPayment();
        $this->submissions->save($submission);
        $this->reservations?->hold($wizard, $submission, $submission->getData());

        return $payment;
    }

    // The handler checks the age again, so a transport that ignores the delay cannot send it early.
    private function scheduleReminder(FormInterface $wizard, SubmissionInterface $submission): void
    {
        $reminder = $wizard->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);
        if (! $reminder->enabled) {
            return;
        }

        $this->bus->dispatch(
            new SendStatusMail($submission->getUuid(), StatusMailType::PaymentReminder->value),
            [new DelayStamp($reminder->afterHours * 3_600_000)],
        );
    }
}
