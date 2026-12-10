<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * The seller of the shop settings; until they are saved, the Dutch seller charging VAT that prices were
 * calculated for before.
 *
 * @internal
 */
final readonly class StoredSellerTaxProfile implements SellerTaxProfileInterface
{
    private DefaultSellerTaxProfile $fallback;

    public function __construct(
        private ShopSettingsRepositoryInterface $settings,
    ) {
        $this->fallback = new DefaultSellerTaxProfile();
    }

    #[\Override]
    public function getJurisdiction(): TaxJurisdiction
    {
        return $this->settings->find()?->getJurisdiction() ?? $this->fallback->getJurisdiction();
    }

    #[\Override]
    public function chargesTax(): bool
    {
        return $this->settings->find()?->chargesTax() ?? $this->fallback->chargesTax();
    }

    #[\Override]
    public function registrations(): array
    {
        $countries = $this->settings->find()?->getVatRegistrationsOutsideEu() ?? [];

        return array_map(TaxJurisdiction::country(...), $countries);
    }
}
