<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompleteWizardResult;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\CompleteWizard;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;

/**
 * Stores the submission and either completes it right away or hands it to the completion gate.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class CompleteWizardHandler
{
    public function __construct(
        private WizardSubmissionCreatorInterface $submissionCreator,
        private CompletionGateInterface $completionGate,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function __invoke(CompleteWizard $message): CompleteWizardResult
    {
        $result = $this->submissionCreator->create($message->wizard, $message->data, $message->currency, $message->returnUrl);
        $submission = $result['submission'];

        if (! $result['held']) {
            $this->eventDispatcher->dispatch(new WizardSubmissionCompletedEvent($message->wizard, $submission));
            $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));

            return new CompleteWizardResult($message->wizard->getUuid(), null);
        }

        return new CompleteWizardResult(
            $message->wizard->getUuid(),
            $this->completionGate->start($message->wizard, $submission),
        );
    }
}
