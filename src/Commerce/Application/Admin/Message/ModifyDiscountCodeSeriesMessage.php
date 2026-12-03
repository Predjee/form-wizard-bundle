<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Changes a series (applying to all its codes) and adds `addCodes` new codes when given. The handler returns the series.
 *
 * @internal
 */
final readonly class ModifyDiscountCodeSeriesMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $uuid,
        public array $data,
    ) {
    }
}
