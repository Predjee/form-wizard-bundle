<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\ExtraPayment;

use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

/**
 * Completed payments an order does not keep and that were not sent back yet: paid a second time, or paid after the
 * registration was cancelled.
 *
 * @internal
 */
interface ExtraPaymentsInterface
{
    /**
     * @param list<string> $submissionUuids
     *
     * @return array<string, non-empty-list<SubmissionPaymentInterface>> by submission uuid, oldest first; submissions
     *                                                                   without extra payments are left out
     */
    public function ofSubmissions(array $submissionUuids): array;

    /**
     * @return list<string> uuids of the form's submissions with an extra payment
     */
    public function submissionsOf(string $formUuid): array;
}
