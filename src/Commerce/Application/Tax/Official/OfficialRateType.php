<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax\Official;

/**
 * @api
 */
enum OfficialRateType: string
{
    case Standard = 'standard';
    case Reduced = 'reduced';
}
