<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Monitoring;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Commerce\Application\Tax\Official\ShopTaxRateFindings;
use Yiggle\Hive\Commerce\Application\Tax\Official\TaxRateCheckLog;
use Yiggle\Hive\Processing\Application\Monitoring\ProcessingSignalProviderInterface;
use Yiggle\Hive\Processing\Application\Monitoring\Signal;
use Yiggle\Hive\Processing\Application\Monitoring\SignalStatus;

/**
 * The weekly check of the official VAT rates, while it is switched on: an error when the last run could not read
 * them, a warning per open finding, unknown before the first run or after a cache clear.
 *
 * @internal
 */
final readonly class TaxRateCheckSignalProvider implements ProcessingSignalProviderInterface
{
    public const string TAX_RATE_CHECK = 'tax_rate_check';

    public function __construct(
        private TaxRateCheckLog $log,
        private ShopTaxRateFindings $findings,
        #[Autowire(param: 'yiggle_hive.commerce.tax_rate_check.enabled')]
        private bool $enabled = false,
    ) {
    }

    #[\Override]
    public function signals(\DateTimeImmutable $now): array
    {
        if (! $this->enabled) {
            return [];
        }

        $last = $this->log->last();
        $open = \count($this->findings->open());
        $status = match (true) {
            $last === null => SignalStatus::Unknown,
            $last['failed'] => SignalStatus::Error,
            $open > 0 => SignalStatus::Warning,
            default => SignalStatus::Ok,
        };

        return [new Signal(self::TAX_RATE_CHECK, $status, $open, $last['at'] ?? null)];
    }

    #[\Override]
    public function thresholds(): array
    {
        return [];
    }
}
