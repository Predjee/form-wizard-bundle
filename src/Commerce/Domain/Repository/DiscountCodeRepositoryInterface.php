<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;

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
