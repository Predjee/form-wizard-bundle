<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

interface WizardPaymentInitiatorInterface
{
    public function startPayment(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission
    ): ?string;
}
