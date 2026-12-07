<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Submission\Application\Admin\Message\ModifySubmissionMessage;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivity;
use Yiggle\Hive\Submission\Application\Admin\SubmissionActivityLogInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionNotFound;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifySubmissionMessageHandler
{
    private const int MAX_NOTE_LENGTH = 10_000;

    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private SubmissionActivityLogInterface $activity,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ModifySubmissionMessage $message): WizardSubmissionInterface
    {
        $submission = $this->submissions->findByUuid($message->uuid) ?? throw SubmissionNotFound::withUuid($message->uuid);

        if ($message->handled !== ($submission->getHandledAt() !== null)) {
            $submission->setHandledAt($message->handled ? $this->clock->now() : null);
        }

        $note = trim($message->internalNote ?? '');
        $submission->setInternalNote($note === '' ? null : mb_substr($note, 0, self::MAX_NOTE_LENGTH));
        $this->activity->record(SubmissionActivity::modified($submission));

        return $submission;
    }
}
