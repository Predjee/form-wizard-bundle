<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * A price waiting for its tax decision, and how it becomes a receipt line once decided.
 *
 * @internal
 */
final readonly class TaxedLine
{
    /**
     * @param \Closure(PricedAmount): ReceiptLine $line
     */
    public function __construct(
        public int $cents,
        public TaxCategory $category,
        public bool $includesTax,
        public ?SupplyKind $supplyKind,
        public \Closure $line,
    ) {
    }
}
