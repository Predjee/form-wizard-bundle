<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Scheduler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Commerce\Application\Message\CheckOfficialTaxRates;
use Yiggle\Hive\Commerce\Application\Tax\Official\TaxRateCheck;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class CheckOfficialTaxRatesHandler
{
    public function __construct(
        private TaxRateCheck $check,
    ) {
    }

    public function __invoke(CheckOfficialTaxRates $message): void
    {
        $this->check->run();
    }
}
