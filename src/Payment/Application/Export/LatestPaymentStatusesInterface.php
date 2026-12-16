<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Export;

use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;

/**
 * So an export batch costs one query.
 *
 * @internal
 */
interface LatestPaymentStatusesInterface
{
    /**
     * @param list<string> $submissionUuids
     *
     * @return array<string, PaymentStatus> keyed by submission uuid; submissions without a payment are left out
     */
    public function latestStatusesOf(array $submissionUuids): array;
}
