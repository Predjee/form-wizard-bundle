<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * @internal
 */
final readonly class TaxedLine
{
    /**
     * @param \Closure(PricedAmount): ReceiptLine $line
     */
    public function __construct(
        public int $minor,
        public TaxCategory $category,
        public bool $includesTax,
        public SupplyKind $supplyKind,
        public \Closure $line,
    ) {
    }
}
