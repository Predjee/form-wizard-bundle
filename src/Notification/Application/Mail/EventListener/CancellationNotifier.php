<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Mail\RegistrationMailType;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCancelledEvent;

/**
 * Tells the person their registration is cancelled, when the form has that mail switched on.
 *
 * @internal
 */
final readonly class CancellationNotifier
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener]
    public function __invoke(SubmissionCancelledEvent $event): void
    {
        if ($event->form->getMailSettings()->getStatusMail(RegistrationMailType::RegistrationCancelled)->enabled) {
            $this->bus->dispatch(new SendStatusMail($event->submission->getUuid(), RegistrationMailType::RegistrationCancelled->value));
        }
    }
}
