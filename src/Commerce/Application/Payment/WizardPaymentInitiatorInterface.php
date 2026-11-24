<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

interface WizardPaymentInitiatorInterface
{
    public function startPayment(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission
    ): ?string;
}
