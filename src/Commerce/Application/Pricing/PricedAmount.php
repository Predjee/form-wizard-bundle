<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Pricing;

use Yiggle\Hive\Form\Domain\Vat\VatPart;

/**
 * What the customer pays for one price, the VAT in it, and whether the price as entered already included that VAT.
 *
 * @internal
 */
final readonly class PricedAmount
{
    /**
     * @param list<VatPart> $vatParts
     */
    public function __construct(
        public int $grossCents,
        public array $vatParts,
        public bool $includesVat,
    ) {
    }
}
