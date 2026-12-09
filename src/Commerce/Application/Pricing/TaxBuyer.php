<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Pricing;

use Yiggle\Hive\Commerce\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;

/**
 * Who buys on a form and what the form sells by default: the part of a tax question that is the same for every
 * line of one receipt (ADR 027).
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
