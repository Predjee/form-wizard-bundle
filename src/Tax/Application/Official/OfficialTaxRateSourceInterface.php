<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Official;

/**
 * The bundle reads the European Commission's Taxes in Europe Database; alias this interface to read another source.
 * What it returns is compared, never charged.
 *
 * @api
 */
interface OfficialTaxRateSourceInterface
{
    /**
     * Announced changes included.
     *
     * @param non-empty-list<string> $countries ISO 3166 alpha-2 codes
     * @return list<OfficialTaxRate>
     * @throws OfficialTaxRatesUnavailable when the source cannot be reached or answers something unexpected
     */
    public function rates(array $countries, \DateTimeImmutable $from, \DateTimeImmutable $to): array;
}
