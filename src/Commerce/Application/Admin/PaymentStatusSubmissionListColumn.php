<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin;

use Yiggle\Hive\Commerce\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListColumnInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The state of the latest payment per submission; the admin renders it as a status badge.
 *
 * @internal
 */
final readonly class PaymentStatusSubmissionListColumn implements SubmissionListColumnInterface
{
    public function __construct(
        private LatestPaymentStatusesInterface $payments,
    ) {
    }

    #[\Override]
    public function columns(array $submissions, string $locale): array
    {
        if ($submissions === []) {
            return [];
        }
        $uuids = array_map(static fn (WizardSubmissionInterface $submission): string => $submission->getUuid(), $submissions);
        $statuses = $this->payments->latestStatusesOf($uuids);

        $columns = [];
        foreach ($uuids as $uuid) {
            $columns[$uuid] = [
                'paymentStatus' => ($statuses[$uuid] ?? null)?->value,
            ];
        }

        return $columns;
    }
}
