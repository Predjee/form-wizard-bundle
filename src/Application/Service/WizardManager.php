<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Application\Contract\CompletionGateInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardCompletionInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Message\ProcessSubmission;

/**
 * @internal This class is part of the internal implementation of the FormWizard bundle
 *           and is not considered a public extension point. It may change or be removed
 *           without notice between minor versions.
 */
final readonly class WizardManager implements WizardCompletionInterface
{
    public function __construct(
        private WizardSubmissionCreatorInterface $submissionCreator,
        private CompletionGateInterface $completionGate,
        private MessageBusInterface $bus,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function complete(WizardFormInterface $wizard, WizardFlowData $data, string $currency): ?string
    {
        return $this->processCompletion($wizard, $data, $currency);
    }

    public function processCompletion(WizardFormInterface $wizard, WizardFlowData $data, string $currency): ?string
    {
        $result = $this->submissionCreator->create($wizard, $data, $currency);
        $submission = $result['submission'];

        if (! $result['held']) {
            $this->eventDispatcher->dispatch(new WizardSubmissionCompletedEvent($wizard, $submission));
            $this->bus->dispatch(new ProcessSubmission($submission->getUuid()));

            return null;
        }

        return $this->completionGate->start($wizard, $submission);
    }
}
