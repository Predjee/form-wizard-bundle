<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Tax;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;

final readonly class FixedSellerTaxProfile implements SellerTaxProfileInterface
{
    /**
     * @param list<string> $registeredIn
     */
    public function __construct(
        private string $country = 'NL',
        private bool $chargesTax = true,
        private array $registeredIn = [],
    ) {
    }

    #[\Override]
    public function getJurisdiction(): TaxJurisdiction
    {
        return TaxJurisdiction::fromCode($this->country);
    }

    #[\Override]
    public function chargesTax(): bool
    {
        return $this->chargesTax;
    }

    #[\Override]
    public function registrations(): array
    {
        return array_map(TaxJurisdiction::country(...), $this->registeredIn);
    }
}
