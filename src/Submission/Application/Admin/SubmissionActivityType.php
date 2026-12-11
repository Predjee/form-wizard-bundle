<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

/**
 * @internal
 */
enum SubmissionActivityType
{
    case Modified;
    case Cancelled;
    case Removed;
}
