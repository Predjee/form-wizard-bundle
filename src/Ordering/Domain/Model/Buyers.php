<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * @api
 */
enum Buyers: string
{
    case Consumers = 'consumers';
    case ConsumersAndBusinesses = 'consumers_and_businesses';
    case Businesses = 'businesses';

    public function includesBusinesses(): bool
    {
        return $this !== self::Consumers;
    }
}
