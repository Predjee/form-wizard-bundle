<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * Who buys on a form and what the form sells by default: the part of a tax question that is the same for every
 * line of one receipt.
 *
 * @internal
 */
final readonly class TaxBuyer
{
    public function __construct(
        public CustomerTaxProfile $customer,
        public SupplyKind $supplyKind,
    ) {
    }
}
