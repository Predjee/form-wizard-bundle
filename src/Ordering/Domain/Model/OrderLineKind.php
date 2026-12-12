<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * @api
 * @experimental
 */
enum OrderLineKind: string
{
    case Item = 'item';
    case Discount = 'discount';
}
