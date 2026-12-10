<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Pricing;

use Psr\Clock\ClockInterface;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\Hive\Commerce\Application\Tax\TaxQuestion;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolverInterface;
use Yiggle\Hive\Form\Domain\Vat\VatPart;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * Applies VAT to one price. An item's own tax category comes before the field's, its own supply kind before the
 * form's; a price without a category carries no VAT.
 *
 * @internal
 *
 * @phpstan-import-type Config from Types
 */
final readonly class LineVat
{
    public function __construct(
        private TaxRateResolverInterface $taxRates,
        private SellerTaxProfileInterface $seller,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param Config $config the field's VAT settings: `vatRate` and `pricesExcludeVat`
     */
    public function apply(int $cents, array $config, TaxBuyer $buyer, ?TaxCategory $itemCategory = null, ?SupplyKind $itemSupplyKind = null): PricedAmount
    {
        $category = $itemCategory ?? TaxCategory::fromConfig($config['vatRate'] ?? null);
        if ($category === null) {
            return new PricedAmount($cents, [], true);
        }

        $includesVat = ($config['pricesExcludeVat'] ?? false) !== true;
        $decision = $this->taxRates->decide(new TaxQuestion(
            category: $category,
            sellerCountry: $this->seller->getCountry(),
            date: $this->clock->now(),
            sellerChargesVat: $this->seller->chargesVat(),
            customerCountry: $buyer->customer->country,
            business: $buyer->customer->business,
            validVatNumber: $buyer->customer->hasValidVatNumber(),
            supplyKind: $itemSupplyKind ?? $buyer->supplyKind,
            sellerAboveEuThreshold: $this->seller->isAboveEuThreshold(),
            sellerRegisteredOutsideEu: $this->seller->registeredOutsideEu(),
        ));
        $part = VatPart::forLine($decision, $cents, $includesVat);

        return new PricedAmount($part->grossCents, [$part], $includesVat);
    }
}
