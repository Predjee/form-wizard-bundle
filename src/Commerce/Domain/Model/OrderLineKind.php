<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Model;

/**
 * @api
 */
enum OrderLineKind: string
{
    case Item = 'item';
    case Discount = 'discount';
}
