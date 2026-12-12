<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Official;

/**
 * @api
 * @experimental
 */
enum OfficialRateType: string
{
    case Standard = 'standard';
    case Reduced = 'reduced';
}
