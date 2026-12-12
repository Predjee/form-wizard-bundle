<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

final class InvoicesDisabledTestKernel extends MinimalTestKernel
{
    #[\Override]
    protected function invoicesEnabled(): bool
    {
        return false;
    }
}
