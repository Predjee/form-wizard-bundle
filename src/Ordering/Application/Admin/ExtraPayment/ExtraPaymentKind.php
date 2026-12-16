<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\ExtraPayment;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Why the order does not keep a payment, as the inbox names it.
 *
 * @internal
 */
enum ExtraPaymentKind: string
{
    case PaidTwice = 'paid_twice';
    case PaidAfterCancelling = 'paid_after_cancelling';

    public static function of(SubmissionInterface $submission): self
    {
        return $submission->getStatus() === SubmissionStatus::Cancelled ? self::PaidAfterCancelling : self::PaidTwice;
    }
}
