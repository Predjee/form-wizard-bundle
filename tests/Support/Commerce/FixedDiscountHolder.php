<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Yiggle\Hive\Commerce\Application\Discount\DiscountHolderInterface;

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
