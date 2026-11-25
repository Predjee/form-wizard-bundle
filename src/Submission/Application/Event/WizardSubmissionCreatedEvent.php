<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Event;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @api
 */
final readonly class WizardSubmissionCreatedEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public WizardFormInterface $form,
        public WizardSubmissionInterface $submission,
        public array $payload,
    ) {
    }
}
