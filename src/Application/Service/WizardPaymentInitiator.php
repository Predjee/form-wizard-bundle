<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Yiggle\FormWizardBundle\Application\Contract\EventBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Event\WizardPaymentInitiatedEvent;
use Yiggle\FormWizardBundle\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Message\SendStatusMail;

/**
 * @internal Responsible for initiating payment flows. This class is an internal
 *           orchestration service and not part of the public API.
 */
final readonly class WizardPaymentInitiator implements WizardPaymentInitiatorInterface
{
    public function __construct(
        private PaymentProviderRegistryInterface $providers,
        private WizardSubmissionRepositoryInterface $submissions,
        private EventBusInterface $eventBus,
        private MessageBusInterface $bus,
        private ?CapacityService $capacity = null,
    ) {
    }

    /**
     * @throws \RuntimeException when payment initiation fails.
     */
    public function startPayment(WizardFormInterface $wizard, WizardSubmissionInterface $submission): string
    {
        $alias = $wizard->getPaymentSettings()->getPaymentProvider();
        if (! $alias) {
            throw new \RuntimeException('Wizard has no payment provider configured.');
        }

        $provider = $this->providers->get($alias);

        // The place is reserved before the payment starts, outside the lock so the provider call never holds it.
        $reserve = function () use ($submission): void {
            $submission->setStatus(PaymentStatus::Pending);
            $submission->setPaymentStartedAt(new \DateTimeImmutable());
            $this->submissions->save($submission);
        };
        if ($this->capacity !== null) {
            $this->capacity->guard($wizard, $submission->getData(), $reserve, $submission->getUuid());
        } else {
            $reserve();
        }

        try {
            $paymentUrl = $provider->startPayment($submission);
            if (! is_string($paymentUrl) || trim($paymentUrl) === '') {
                throw new \RuntimeException(sprintf('Payment provider "%s" returned an empty paymentUrl.', $alias));
            }
        } catch (\Throwable $exception) {
            $submission->setStatus(PaymentStatus::Failed);
            $this->submissions->save($submission);

            throw $exception;
        }

        $this->submissions->save($submission);
        $this->eventBus->dispatch(new WizardPaymentInitiatedEvent($wizard, $submission, $paymentUrl));
        $this->scheduleReminder($wizard, $submission);

        return $paymentUrl;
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
