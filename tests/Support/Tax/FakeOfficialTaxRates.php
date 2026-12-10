<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Tax;

use Yiggle\Hive\Tax\Application\Official\OfficialTaxRate;
use Yiggle\Hive\Tax\Application\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Tax\Application\Official\OfficialTaxRatesUnavailable;

final class FakeOfficialTaxRates implements OfficialTaxRateSourceInterface
{
    /**
     * @param list<OfficialTaxRate>|null $rates null for a source that cannot be reached
     */
    public function __construct(
        public ?array $rates = [],
    ) {
    }

    #[\Override]
    public function rates(array $countries, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->rates ?? throw new OfficialTaxRatesUnavailable('The fake source is down.');
    }
}
