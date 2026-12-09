<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Tax\Official;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateFindingRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;

/**
 * Reads the official rates of every member state for the coming year, compares them with the rates the shop would
 * charge and keeps what differs as findings. A source that fails leaves the findings as they were; nothing it reads
 * is ever charged.
 *
 * @internal
 */
final readonly class TaxRateCheck
{
    public const int DAYS_AHEAD = 365;

    public function __construct(
        private OfficialTaxRateSourceInterface $source,
        private OfficialRateComparison $comparison,
        private TaxRates $rates,
        private TaxRateFindingRepositoryInterface $findings,
        private TaxRateCheckLog $log,
        private ClockInterface $clock,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return int|null the number of findings, or null when the official rates could not be read
     */
    public function run(): ?int
    {
        $now = $this->clock->now();
        $today = $now->setTime(0, 0);
        try {
            $official = $this->source->rates(EuMemberStates::CODES, $today, $today->modify(\sprintf('+%d days', self::DAYS_AHEAD)));
        } catch (OfficialTaxRatesUnavailable $exception) {
            $this->logger->error('Official VAT rates could not be read; findings stay as they were: {reason}', [
                'reason' => $exception->getMessage(),
                'exception' => $exception,
            ]);
            $this->log->failed($now);

            return null;
        }

        // A long-running worker would otherwise compare with the rates it read at start.
        $this->rates->reset();
        $findings = $this->comparison->findings($official, $now);
        $this->findings->replaceAll($findings);
        $this->log->succeeded($now);
        $this->logger->info('Official VAT rates checked: {count} findings.', [
            'count' => \count($findings),
        ]);

        return \count($findings);
    }
}
