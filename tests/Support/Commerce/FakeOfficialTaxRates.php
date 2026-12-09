<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRatesUnavailable;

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
