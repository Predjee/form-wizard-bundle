<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\ExtraPayment;

use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListColumnInterface;

/**
 * Marks a registration that holds money its order does not keep, so the inbox can flag it.
 *
 * @internal
 */
final readonly class ExtraPaymentSubmissionListColumn implements SubmissionListColumnInterface
{
    public const string FIELD = 'extraPayment';

    public function __construct(
        private ExtraPaymentsInterface $extraPayments,
    ) {
    }

    #[\Override]
    public function columns(array $submissions, string $locale): array
    {
        $byUuid = [];
        foreach ($submissions as $submission) {
            $byUuid[$submission->getUuid()] = $submission;
        }

        $columns = [];
        foreach (array_keys($this->extraPayments->ofSubmissions(array_keys($byUuid))) as $uuid) {
            $columns[$uuid] = [
                self::FIELD => ExtraPaymentKind::of($byUuid[$uuid])->value,
            ];
        }

        return $columns;
    }
}
