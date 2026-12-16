<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentRepositoryInterface;

/**
 * The submission does not know them.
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
