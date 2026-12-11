<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Event;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * A payment attempt started at the provider and the user is about to be redirected to `$paymentUrl`. Dispatched
 * synchronously once per attempt, so also on every retry.
 *
 * @api
 * @experimental
 */
final readonly class PaymentInitiatedEvent
{
    public function __construct(
        public FormInterface $form,
        public SubmissionInterface $submission,
        public string $paymentUrl,
        public SubmissionPaymentInterface $payment,
    ) {
    }
}
