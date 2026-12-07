<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Yiggle\Hive\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;

/**
 * Reads payment attempts in commerce-enabled functional tests; the submission does not know them.
 */
trait PaymentLookup
{
    private function payments(): SubmissionPaymentRepositoryInterface
    {
        $payments = self::getContainer()->get(SubmissionPaymentRepositoryInterface::class);
        self::assertInstanceOf(SubmissionPaymentRepositoryInterface::class, $payments);

        return $payments;
    }
}
