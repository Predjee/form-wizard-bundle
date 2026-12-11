<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Event;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Starting a payment attempt failed; the attempt is marked `failed` and the error is rethrown after the listeners
 * ran. Dispatched synchronously. A payment the provider later reports as failed does not dispatch this event: the
 * submission stays `awaiting_payment` and the payment-failed status mail covers it.
 *
 * @api
 * @experimental
 */
final readonly class PaymentFailedEvent
{
    public function __construct(
        public FormInterface $wizard,
        public SubmissionInterface $submission,
        public \Throwable $error,
        /**
         * The failed attempt; null when starting failed before an attempt was created (e.g. no places left).
         */
        public ?SubmissionPaymentInterface $payment = null,
    ) {
    }
}
