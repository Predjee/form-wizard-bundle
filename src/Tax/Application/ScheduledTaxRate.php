<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;

/**
 * @internal
 */
final readonly class ScheduledTaxRate
{
    public function __construct(
        public int $ratePpm,
        public \DateTimeImmutable $since,
        public string $source,
        public bool $setByAdministrator = false,
        public ?int $entryId = null,
    ) {
    }

    /**
     * As official EU sources publish it: never more than two decimals.
     */
    public function basisPoints(): int
    {
        return intdiv($this->ratePpm, TaxDecision::PPM_PER_PERCENT / 100);
    }
}
