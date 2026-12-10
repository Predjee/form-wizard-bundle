<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * Everything a tax decision depends on. Countries are ISO 3166 alpha-2 codes; a null customer country means the
 * customer buys in the seller's country. `sellerAboveEuThreshold` is the seller's answer to the EU threshold of
 * EUR 10,000 a year in goods sent and digital services to consumers abroad, or their OSS registration;
 * `sellerRegisteredOutsideEu` the countries outside the EU where the seller is registered for VAT.
 *
 * @api
 */
final readonly class TaxQuestion
{
    /**
     * @param list<string> $sellerRegisteredOutsideEu
     */
    public function __construct(
        public TaxCategory $category,
        public string $sellerCountry,
        public \DateTimeImmutable $date,
        public bool $sellerChargesVat = true,
        public ?string $customerCountry = null,
        public bool $business = false,
        public bool $validVatNumber = false,
        public SupplyKind $supplyKind = SupplyKind::Admission,
        public bool $sellerAboveEuThreshold = false,
        public array $sellerRegisteredOutsideEu = [],
    ) {
    }
}
