<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * What every form calculated with before the shop settings existed.
 *
 * @internal
 */
final readonly class DefaultSellerTaxProfile implements SellerTaxProfileInterface
{
    #[\Override]
    public function getJurisdiction(): TaxJurisdiction
    {
        return TaxJurisdiction::country('NL');
    }

    #[\Override]
    public function chargesTax(): bool
    {
        return true;
    }

    #[\Override]
    public function registrations(): array
    {
        return [];
    }
}
