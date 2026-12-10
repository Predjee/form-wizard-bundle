<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;

final readonly class FixedSellerTaxProfile implements SellerTaxProfileInterface
{
    /**
     * @param list<string> $registeredOutsideEu
     */
    public function __construct(
        private string $country = 'NL',
        private bool $chargesVat = true,
        private bool $aboveEuThreshold = false,
        private array $registeredOutsideEu = [],
    ) {
    }

    #[\Override]
    public function getCountry(): string
    {
        return $this->country;
    }

    #[\Override]
    public function chargesVat(): bool
    {
        return $this->chargesVat;
    }

    #[\Override]
    public function isAboveEuThreshold(): bool
    {
        return $this->aboveEuThreshold;
    }

    #[\Override]
    public function registeredOutsideEu(): array
    {
        return $this->registeredOutsideEu;
    }
}
