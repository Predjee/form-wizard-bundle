<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Intl\Countries;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;

/**
 * The registered regimes, highest priority first.
 *
 * @internal
 */
final readonly class TaxRegimeRegistry
{
    /**
     * Below every regime a host or bundle registers: the regime that supports any seller.
     */
    public const int FALLBACK_PRIORITY = -1000;

    /**
     * @param iterable<string|int, TaxRegimeInterface> $regimes by alias
     */
    public function __construct(
        #[AutowireIterator(AsTaxRegime::TAG, indexAttribute: 'alias')]
        private iterable $regimes = [],
    ) {
    }

    /**
     * @throws NoTaxRegimeSupportsTheSeller
     */
    public function regimeFor(TaxJurisdiction $seller): TaxRegimeInterface
    {
        return $this->find($seller)[1];
    }

    /**
     * @throws NoTaxRegimeSupportsTheSeller
     */
    public function aliasFor(TaxJurisdiction $seller): string
    {
        return (string) $this->find($seller)[0];
    }

    /**
     * The countries a seller can be based in whose regime taxes per state or province.
     *
     * @return list<string>
     */
    public function countriesTaxedPerRegion(): array
    {
        return array_values(array_filter(
            Countries::getCountryCodes(),
            function (string $country): bool {
                try {
                    return $this->regimeFor(TaxJurisdiction::country($country))->taxesPerRegion();
                } catch (NoTaxRegimeSupportsTheSeller) {
                    return false;
                }
            },
        ));
    }

    /**
     * @return array{string|int, TaxRegimeInterface}
     */
    private function find(TaxJurisdiction $seller): array
    {
        foreach ($this->regimes as $alias => $regime) {
            if ($regime->supports($seller)) {
                return [$alias, $regime];
            }
        }

        throw new NoTaxRegimeSupportsTheSeller($seller);
    }
}
