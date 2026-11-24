<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

final readonly class WizardPaymentFailedEvent
{
    public function __construct(
        public WizardFormInterface $wizard,
        public WizardSubmissionInterface $submission,
        public \Throwable $error,
        /**
         * The failed attempt; null when starting failed before an attempt was created (e.g. no places left).
         */
        public ?SubmissionPayment $payment = null,
    ) {
    }
}
