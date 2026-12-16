<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

/**
 * @internal
 */
enum HeldResultType
{
    case NotFound;
    case Forbidden;
    case Redirect;
    case Show;

    /**
     * The visitor is not sent to pay.
     */
    case SoldOut;
}
