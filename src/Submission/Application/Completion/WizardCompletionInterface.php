<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;

interface WizardCompletionInterface
{
    public function complete(WizardFormInterface $wizard, WizardFlowData $data, string $currency): ?string;
}
