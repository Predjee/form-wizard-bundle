<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Payment attempts of submissions. The submission does not know its payments; the money contexts look them up here.
 *
 * @api
 * @experimental
 * @use-only
 */
interface SubmissionPaymentRepositoryInterface
{
    /**
     * @return list<SubmissionPaymentInterface> every attempt of the submission, oldest first
     */
    public function paymentsOf(SubmissionInterface $submission): array;

    /**
     * The most recent attempt, or null when the submission has none.
     */
    public function latestOf(SubmissionInterface $submission): ?SubmissionPaymentInterface;

    public function findByProviderReference(string $providerReference): ?SubmissionPaymentInterface;
}
