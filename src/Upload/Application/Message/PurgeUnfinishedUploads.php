<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Application\Message;

/**
 * @internal
 */
final readonly class PurgeUnfinishedUploads
{
    public const int MAX_AGE_HOURS = 24;
}
