<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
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
     * @param iterable<TaxRegimeInterface> $regimes
     */
    public function __construct(
        #[AutowireIterator(AsTaxRegime::TAG)]
        private iterable $regimes = [],
    ) {
    }

    /**
     * @throws NoTaxRegimeSupportsTheSeller
     */
    public function regimeFor(TaxJurisdiction $seller): TaxRegimeInterface
    {
        foreach ($this->regimes as $regime) {
            if ($regime->supports($seller)) {
                return $regime;
            }
        }

        throw new NoTaxRegimeSupportsTheSeller($seller);
    }
}
