<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Domain\Model;

/**
 * Who buys through a paying form: the answer to "Who buys?" in the shop settings, or a form's own.
 *
 * @api
 * @experimental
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
