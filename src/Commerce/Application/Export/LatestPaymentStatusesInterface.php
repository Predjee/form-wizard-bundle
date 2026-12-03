<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Export;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;

/**
 * Status of the latest payment of many submissions in one lookup, so an export batch costs one query.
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
