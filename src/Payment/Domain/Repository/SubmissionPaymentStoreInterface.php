<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;

/**
 * @internal
 */
interface SubmissionPaymentStoreInterface extends SubmissionPaymentRepositoryInterface
{
    /**
     * The caller flushes; saving the submission flushes it too.
     */
    public function add(SubmissionPayment $payment): void;

    /**
     * Only while it still is $from, so a webhook and the customer's return that see the same change apply it once.
     *
     * @return bool false when another request changed the status first
     */
    public function claimTransition(SubmissionPayment $payment, PaymentStatus $from, PaymentStatus $to): bool;

    /**
     * Started in the window without a final status: usually a missed webhook.
     */
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int;
}
