<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Discount;

use Yiggle\Hive\Discount\Application\DiscountHolderInterface;

final class FixedDiscountHolder implements DiscountHolderInterface
{
    public function __construct(
        public string $id = 'visitor-a',
    ) {
    }

    #[\Override]
    public function id(): string
    {
        return $this->id;
    }
}
