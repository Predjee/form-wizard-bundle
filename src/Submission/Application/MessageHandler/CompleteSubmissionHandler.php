<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionResult;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreatorInterface;
use Yiggle\Hive\Submission\Application\Message\CompleteSubmission;
use Yiggle\Hive\Submission\Application\Message\ProcessSubmission;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCompletedEvent;

/**
 * Stores the submission and either completes it right away or hands it to the completion gate.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class CompleteSubmissionHandler
{
    public function __construct(
        private SubmissionCreatorInterface $submissionCreator,
        private CompletionGateInterface $completionGate,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(CompleteSubmission $message): CompletionResult
    {
        $result = $this->submissionCreator->create($message->wizard, $message->data, $message->currency, $message->returnUrl);
        $submission = $result['submission'];

        if (! $result['held']) {
            $this->eventDispatcher->dispatch(new SubmissionCompletedEvent($message->wizard, $submission));
            $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));

            return new CompletionResult($message->wizard->getUuid(), null);
        }

        return new CompletionResult(
            $message->wizard->getUuid(),
            $this->completionGate->start($message->wizard, $submission),
        );
    }
}
