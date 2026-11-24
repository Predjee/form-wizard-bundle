<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Event;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

final readonly class WizardSubmissionCompletedEvent
{
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardSubmissionInterface $submission,
    ) {
    }
}
