<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * A null customer country means the customer buys in the seller's country. `sellerAboveEuThreshold` is the answer to
 * the EU threshold of EUR 10,000 a year in goods sent and digital services to consumers abroad, or an OSS registration.
 *
 * @internal
 */
final readonly class EuVatQuestion
{
    /**
     * @param list<string> $sellerRegisteredOutsideEu
     */
    public function __construct(
        public TaxCategory $category,
        public string $sellerCountry,
        public \DateTimeImmutable $date,
        public ?string $customerCountry = null,
        public bool $business = false,
        public bool $validVatNumber = false,
        public SupplyKind $supplyKind = SupplyKind::Admission,
        public bool $sellerAboveEuThreshold = false,
        public array $sellerRegisteredOutsideEu = [],
    ) {
    }
}
