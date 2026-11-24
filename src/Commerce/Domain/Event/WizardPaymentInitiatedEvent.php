<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

final readonly class WizardPaymentInitiatedEvent
{
    public function __construct(
        public WizardFormInterface $form,
        public WizardSubmissionInterface $submission,
        public string $paymentUrl,
        public SubmissionPayment $payment,
    ) {
    }
}
