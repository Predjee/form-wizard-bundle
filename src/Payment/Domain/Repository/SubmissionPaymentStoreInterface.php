<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;

/**
 * The payment attempts as the bundle's payment processing stores and changes them.
 *
 * @internal
 */
interface SubmissionPaymentStoreInterface extends SubmissionPaymentRepositoryInterface
{
    /**
     * Persists a new attempt; the caller flushes (saving the submission flushes it too).
     */
    public function add(SubmissionPayment $payment): void;

    /**
     * Moves the stored status from $from to $to only while it still is $from, so a webhook and the customer's
     * return that see the same provider change at the same moment apply it once.
     *
     * @return bool false when another request changed the status first
     */
    public function claimTransition(SubmissionPayment $payment, PaymentStatus $from, PaymentStatus $to): bool;

    /**
     * Payments started in the window that never got a final status, which usually means a missed webhook.
     */
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int;
}
