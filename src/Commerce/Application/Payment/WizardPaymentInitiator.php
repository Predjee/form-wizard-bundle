<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Payment;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Commerce\Application\Discount\DiscountCodeHolds;
use Yiggle\Hive\Commerce\Application\Discount\DiscountCodeTaken;
use Yiggle\Hive\Commerce\Domain\Event\WizardPaymentFailedEvent;
use Yiggle\Hive\Commerce\Domain\Event\WizardPaymentInitiatedEvent;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Commerce\Domain\Model\PaymentStatus;
use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Mail\Application\Message\SendStatusMail;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal Responsible for initiating payment flows. This class is an internal
 *           orchestration service and not part of the public API.
 */
final readonly class WizardPaymentInitiator implements WizardPaymentInitiatorInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $providers,
        private WizardSubmissionRepositoryInterface $submissions,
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
     * On failure the attempt is marked failed, `WizardPaymentFailedEvent` is dispatched and the error rethrown.
     *
     * @throws \RuntimeException when payment initiation fails.
     */
    public function startPayment(WizardFormInterface $wizard, WizardSubmissionInterface $submission): string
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
            $reserve = fn (): SubmissionPayment => $this->reserve($wizard, $submission, $alias);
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
            $this->eventDispatcher->dispatch(new WizardPaymentFailedEvent($wizard, $submission, $exception, $payment instanceof SubmissionPayment ? $payment : null));

            throw $exception;
        }

        $this->submissions->save($submission);

        $this->eventDispatcher->dispatch(new WizardPaymentInitiatedEvent($wizard, $submission, $paymentUrl, $payment));

        $this->scheduleReminder($wizard, $submission);

        return $paymentUrl;
    }

    private function reserve(WizardFormInterface $wizard, WizardSubmissionInterface $submission, string $alias): SubmissionPayment
    {
        $this->discountHolds?->renew($submission->getData());
        $payment = new SubmissionPayment($submission, $submission->getTotalAmountCents() ?? 0, $submission->getCurrency(), $alias);
        $now = $this->clock->now();
        $payment->markStarted($now);
        $this->payments->add($payment);
        // The new attempt restarts the capacity hold; see DoctrineCapacityCounter.
        $submission->startHold($now);
        $submission->setStatus(SubmissionStatus::AwaitingPayment);
        $this->submissions->save($submission);
        $this->reservations?->hold($wizard, $submission, $submission->getData());

        return $payment;
    }

    // The handler checks the age again, so a transport that ignores the delay cannot send it early.
    private function scheduleReminder(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void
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
