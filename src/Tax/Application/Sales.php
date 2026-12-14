<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

/**
 * Who buys through a form, where they live and what its prices can sell: the facts its tax follows.
 *
 * @internal
 */
final readonly class Sales
{
    /**
     * @param non-empty-list<SupplyKind> $kinds
     */
    public function __construct(
        public Buyers $buyers = Buyers::Consumers,
        public SalesRegion $region = SalesRegion::HomeCountry,
        public array $kinds = [SupplyKind::Admission],
    ) {
    }

    public function isAbroad(): bool
    {
        return $this->region === SalesRegion::Abroad;
    }

    /**
     * @param list<SupplyKind> $kinds
     */
    public function sellsAnyOf(array $kinds): bool
    {
        return array_intersect(
            array_map(static fn (SupplyKind $kind): string => $kind->value, $this->kinds),
            array_map(static fn (SupplyKind $kind): string => $kind->value, $kinds),
        ) !== [];
    }
}
