<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Deletes a series with its codes; submissions keep the discount they were given.
 *
 * @internal
 */
final readonly class RemoveDiscountCodeSeriesMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
