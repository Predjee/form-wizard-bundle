<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The submission does not know its payments.
 *
 * @api
 * @use-only
 */
interface SubmissionPaymentRepositoryInterface
{
    /**
     * @return list<SubmissionPaymentInterface> every attempt of the submission, oldest first
     */
    public function paymentsOf(SubmissionInterface $submission): array;

    public function latestOf(SubmissionInterface $submission): ?SubmissionPaymentInterface;

    public function findByProviderReference(string $providerReference): ?SubmissionPaymentInterface;
}
