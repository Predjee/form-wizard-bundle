<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
interface WizardPaymentInitiatorInterface
{
    /**
     * @return string the checkout URL to redirect the visitor to
     */
    public function startPayment(
        WizardFormInterface $wizard,
        WizardSubmissionInterface $submission
    ): string;
}
