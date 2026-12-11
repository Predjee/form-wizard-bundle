<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Brings a fresh submission into a status the way the bundle does.
 */
final class SubmissionStatuses
{
    public static function put(Submission $submission, SubmissionStatus $status): void
    {
        match ($status) {
            SubmissionStatus::Submitted => null,
            SubmissionStatus::AwaitingPayment => $submission->awaitPayment(),
            SubmissionStatus::Completed => $submission->complete(),
            SubmissionStatus::Cancelled => $submission->cancel(),
        };
    }
}
