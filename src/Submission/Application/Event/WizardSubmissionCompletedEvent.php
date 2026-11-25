<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Event;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @api
 */
final readonly class WizardSubmissionCompletedEvent
{
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardSubmissionInterface $submission,
    ) {
    }
}
