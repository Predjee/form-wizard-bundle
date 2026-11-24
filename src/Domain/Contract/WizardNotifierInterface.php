<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

interface WizardNotifierInterface
{
    public function notify(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void;

    public function supports(WizardFormInterface $wizard): bool;
}
