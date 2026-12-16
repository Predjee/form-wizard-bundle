<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Refund;

use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Shared\Domain\Money\Money;

/**
 * @phpstan-import-type RefundLine from Refund
 * @internal
 */
final readonly class RefundPlan
{
    /**
     * @param list<RefundLine> $lines
     * @param bool             $completesOrder whether nothing of the order is left to refund afterwards
     */
    public function __construct(
        public Money $amount,
        public array $lines,
        public bool $completesOrder,
    ) {
    }
}
