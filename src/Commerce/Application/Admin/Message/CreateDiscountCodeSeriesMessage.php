<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Creates a series and generates its codes. Handled on `sulu_message_bus`; the handler returns the new series.
 *
 * @internal
 */
final readonly class CreateDiscountCodeSeriesMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public array $data,
    ) {
    }
}
