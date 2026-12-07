<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Event;

use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * A payment attempt started at the provider and the user is about to be redirected to `$paymentUrl`. Dispatched
 * synchronously once per attempt, so also on every retry.
 *
 * @api
 */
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
