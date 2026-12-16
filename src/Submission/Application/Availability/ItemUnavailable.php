<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Availability;

use Yiggle\Hive\Submission\Domain\Model\ItemReference;

/**
 * @api
 */
final class ItemUnavailable extends \RuntimeException
{
    public function __construct(
        public readonly ItemReference $item,
        public readonly int $requested,
        public readonly int $left,
    ) {
        parent::__construct(\sprintf('Only %d of "%s" left, %d asked.', $left, $item->value, $requested));
    }
}
