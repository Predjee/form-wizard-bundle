<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

use Yiggle\Hive\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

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
    public function getCountry(): string
    {
        return $this->settings->find()?->getCountry() ?? $this->fallback->getCountry();
    }

    #[\Override]
    public function chargesVat(): bool
    {
        return $this->settings->find()?->chargesVat() ?? $this->fallback->chargesVat();
    }

    #[\Override]
    public function isAboveEuThreshold(): bool
    {
        return $this->settings->find()?->isAboveEuThreshold() ?? $this->fallback->isAboveEuThreshold();
    }

    #[\Override]
    public function registeredOutsideEu(): array
    {
        return $this->settings->find()?->getVatRegistrationsOutsideEu() ?? $this->fallback->registeredOutsideEu();
    }
}
