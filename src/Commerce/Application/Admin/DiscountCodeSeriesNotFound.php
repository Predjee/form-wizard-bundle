<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * Thrown when an admin write addresses a discount code series that does not exist.
 *
 * @internal
 */
final class DiscountCodeSeriesNotFound extends \RuntimeException
{
    public static function withUuid(string $uuid): self
    {
        return new self(\sprintf('Discount code series "%s" not found.', $uuid));
    }
}
