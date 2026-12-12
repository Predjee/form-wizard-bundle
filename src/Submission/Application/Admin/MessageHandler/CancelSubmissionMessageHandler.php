<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Submission\Application\Admin\Message\CancelSubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivity;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCancelledEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * The caller has checked edit permission on the form's submissions. Places of a registration that was never
 * completed only waited for a payment, so they always go back; those of a completed one only when asked.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class CancelSubmissionMessageHandler
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
        private SubmissionReservations $reservations,
        private SubmissionActivityLogInterface $activity,
        private EventDispatcherInterface $events,
    ) {
    }

    public function __invoke(CancelSubmissionMessage $message): SubmissionInterface
    {
        $submission = $this->submissions->findByUuid($message->uuid) ?? throw SubmissionNotFound::withUuid($message->uuid);
        $release = $message->releasePlaces || $submission->getStatus() !== SubmissionStatus::Completed;

        $submission->cancel();
        if ($release) {
            $this->reservations->release($submission);
        }
        $this->activity->record(SubmissionActivity::cancelled($submission));
        $this->events->dispatch(new SubmissionCancelledEvent($submission->getForm(), $submission, $release));

        return $submission;
    }
}
