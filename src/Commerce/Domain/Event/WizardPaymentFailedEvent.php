<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Event;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Starting a payment attempt failed; the attempt is marked `failed` and the error is rethrown after the listeners
 * ran. Dispatched synchronously. A payment the provider later reports as failed does not dispatch this event: the
 * submission stays `awaiting_payment` and the payment-failed status mail covers it.
 *
 * @api
 */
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
