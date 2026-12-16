<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * @api
 */
enum SalesRegion: string
{
    case HomeCountry = 'home_country';
    case Abroad = 'abroad';
}
