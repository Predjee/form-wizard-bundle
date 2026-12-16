<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

/**
 * Written after the admin request is flushed.
 *
 * @internal
 */
interface SubmissionActivityLogInterface
{
    public function record(SubmissionActivity $activity): void;
}
