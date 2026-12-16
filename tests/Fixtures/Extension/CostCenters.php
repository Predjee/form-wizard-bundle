<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension;

final class CostCenters
{
    /**
     * @var array<string, string>
     */
    private array $byForm = [];

    public function of(string $formUuid): ?string
    {
        return $this->byForm[$formUuid] ?? null;
    }

    public function set(string $formUuid, ?string $costCenter): void
    {
        if ($costCenter === null) {
            unset($this->byForm[$formUuid]);

            return;
        }

        $this->byForm[$formUuid] = $costCenter;
    }
}
