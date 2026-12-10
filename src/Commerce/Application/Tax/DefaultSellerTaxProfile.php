<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax;

/**
 * A Dutch seller charging VAT: what every form calculated with before the shop settings existed.
 *
 * @internal
 */
final readonly class DefaultSellerTaxProfile implements SellerTaxProfileInterface
{
    #[\Override]
    public function getCountry(): string
    {
        return 'NL';
    }

    #[\Override]
    public function chargesVat(): bool
    {
        return true;
    }

    #[\Override]
    public function isAboveEuThreshold(): bool
    {
        return false;
    }

    #[\Override]
    public function registeredOutsideEu(): array
    {
        return [];
    }
}
