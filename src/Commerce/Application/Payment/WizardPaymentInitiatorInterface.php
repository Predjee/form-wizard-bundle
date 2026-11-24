<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

interface WizardPaymentInitiatorInterface
{
    public function startPayment(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission
    ): ?string;
}
