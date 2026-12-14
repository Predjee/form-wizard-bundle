<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Domain\Model;

/**
 * Where the customers of a paying form live: the answer to "Where are your customers?" in the shop settings, or a form's own.
 *
 * @api
 * @experimental
 */
enum SalesRegion: string
{
    case HomeCountry = 'home_country';
    case Abroad = 'abroad';
}
