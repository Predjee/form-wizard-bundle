<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * Thrown when an admin write addresses a discount code that does not exist.
 *
 * @internal
 */
final class DiscountCodeNotFound extends \RuntimeException
{
    public static function withUuid(string $uuid): self
    {
        return new self(\sprintf('Discount code "%s" not found.', $uuid));
    }
}
