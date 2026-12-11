<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Official;

/**
 * Where the weekly check reads the official VAT rates. The bundle reads the European Commission's Taxes in Europe
 * Database; a host aliases this interface to read another source. What it returns is compared, never charged.
 *
 * @api
 * @experimental
 */
interface OfficialTaxRateSourceInterface
{
    /**
     * Every standard and reduced rate of the given member states that applies on a day between the two dates,
     * announced changes included.
     *
     * @param non-empty-list<string> $countries ISO 3166 alpha-2 codes
     *
     * @return list<OfficialTaxRate>
     *
     * @throws OfficialTaxRatesUnavailable when the source cannot be reached or answers something unexpected
     */
    public function rates(array $countries, \DateTimeImmutable $from, \DateTimeImmutable $to): array;
}
