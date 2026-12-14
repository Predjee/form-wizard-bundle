<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Event;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The customer's bank took a paid payment back. Dispatched synchronously once per payment, after the payment and its
 * order are stored; the amount is `$payment->getChargedBackMinor()`. The customer gets no mail.
 *
 * @api
 * @experimental
 */
final readonly class PaymentChargedBackEvent
{
    public function __construct(
        public SubmissionInterface $submission,
        public SubmissionPaymentInterface $payment,
    ) {
    }
}
