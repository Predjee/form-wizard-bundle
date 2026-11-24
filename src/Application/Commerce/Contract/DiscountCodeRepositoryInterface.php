<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Contract;

use Yiggle\FormWizardBundle\Domain\Entity\DiscountCode;

interface DiscountCodeRepositoryInterface
{
    public function findByCode(string $code): ?DiscountCode;

    /**
     * Counts one use, atomically and only while the code has uses left.
     *
     * @return bool false when the code is unknown or used up
     */
    public function recordUse(string $code): bool;
}
