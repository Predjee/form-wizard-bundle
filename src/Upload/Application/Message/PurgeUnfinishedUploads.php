<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Application\Message;

/**
 * Hourly run of the `yiggle_hive` schedule that deletes uploads of forms never finished.
 *
 * @internal
 */
final readonly class PurgeUnfinishedUploads
{
    public const int MAX_AGE_HOURS = 24;
}
