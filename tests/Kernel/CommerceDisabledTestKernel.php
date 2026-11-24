<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

final class CommerceDisabledTestKernel extends MinimalTestKernel
{
    #[\Override]
    protected function commerceEnabled(): bool
    {
        return false;
    }
}
