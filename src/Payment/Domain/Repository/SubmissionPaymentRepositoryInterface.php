<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Payment attempts of submissions. The submission does not know its payments; Commerce looks them up here.
 *
 * @api
 * @experimental
 * @use-only
 */
interface SubmissionPaymentRepositoryInterface
{
    /**
     * Persists a new attempt; the caller flushes (saving the submission flushes it too).
     *
     * @internal
     */
    public function add(SubmissionPaymentInterface $payment): void;

    /**
     * @return list<SubmissionPaymentInterface> every attempt of the submission, oldest first
     */
    public function paymentsOf(SubmissionInterface $submission): array;

    /**
     * The most recent attempt, or null when the submission has none.
     */
    public function latestOf(SubmissionInterface $submission): ?SubmissionPaymentInterface;

    public function findByProviderReference(string $providerReference): ?SubmissionPaymentInterface;

    /**
     * Moves the stored status from $from to $to only while it still is $from, so a webhook and the customer's
     * return that see the same provider change at the same moment apply it once.
     *
     * @return bool false when another request changed the status first
     *
     * @internal
     */
    public function claimTransition(SubmissionPaymentInterface $payment, PaymentStatus $from, PaymentStatus $to): bool;

    /**
     * Payments started in the window that never got a final status, which usually means a missed webhook.
     */
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int;
}
