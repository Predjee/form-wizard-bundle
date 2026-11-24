<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Message\SendStatusMail;

/**
 * @internal Handles synchronization of payment status updates and triggers follow-up
 *           processing. This service is internal to the bundle.
 */
final readonly class PaymentStatusProcessor
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private PaymentProviderRegistryInterface $registry,
        private EventDispatcherInterface $events,
        private MessageBusInterface $bus,
    ) {
    }

    public function processByTransactionId(string $providerAlias, string $transactionId): ?PaymentStatus
    {
        if ($transactionId === '') {
            return null;
        }

        $submission = $this->submissions->findOneByPaymentReference($transactionId);
        if (! $submission) {
            return null;
        }

        if ($submission->getProvider() !== $providerAlias) {
            throw new PaymentProviderMismatch('The webhook provider does not match the submission provider.');
        }

        $provider = $this->registry->get($providerAlias);
        $newStatus = $provider->fetchStatus($transactionId);

        $oldStatus = $submission->getStatus();

        if (! $oldStatus->canTransitionTo($newStatus)) {
            return $oldStatus;
        }

        if ($oldStatus !== $newStatus) {
            $submission->setStatus($newStatus);
            if ($newStatus === PaymentStatus::Completed) {
                $submission->setPaidAt(new \DateTimeImmutable());
            }
            $this->submissions->save($submission);
        }

        if ($oldStatus !== PaymentStatus::Completed && $newStatus === PaymentStatus::Completed) {
            $wizard = $submission->getForm();
            $this->events->dispatch(new WizardSubmissionCompletedEvent($wizard, $submission));
            $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));
        }

        $failed = StatusMailType::PaymentFailed;
        if (! $failed->appliesTo($oldStatus) && $failed->appliesTo($newStatus) && $submission->getForm()->getMailSettings()->getStatusMail($failed)->enabled) {
            $this->bus->dispatch(new SendStatusMail($submission->getUuid(), $failed->value));
        }

        return $newStatus;
    }

    public function processBySubmissionUuid(string $uuid): ?PaymentStatus
    {
        $submission = $this->submissions->findByUuid($uuid);
        if (! $submission) {
            return null;
        }

        $transactionId = $submission->getPaymentReference();
        $provider = $submission->getProvider();

        if (! $transactionId || ! $provider) {
            return $submission->getStatus();
        }

        return $this->processByTransactionId($provider, $transactionId);
    }
}
