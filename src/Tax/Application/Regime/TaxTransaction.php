<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime;

use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;

/**
 * Every taxable line has a unique key.
 *
 * @api
 */
final readonly class TaxTransaction
{
    /**
     * @param list<TaxJurisdiction> $sellerRegistrations
     * @param non-empty-list<TaxLine> $lines
     */
    public function __construct(
        public TaxJurisdiction $seller,
        public array $sellerRegistrations,
        public CustomerTaxProfile $customer,
        public \DateTimeImmutable $date,
        public array $lines,
    ) {
        $keys = array_map(static fn (TaxLine $line): string => $line->key, $lines);
        if (\count(array_unique($keys)) !== \count($keys)) {
            throw new \InvalidArgumentException('The lines of a tax transaction need unique keys.');
        }
    }
}
