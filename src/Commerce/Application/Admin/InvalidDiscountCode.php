<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * Thrown when the admin submits a discount code that cannot be stored; the message is an `admin` translation key.
 *
 * @internal
 */
final class InvalidDiscountCode extends \InvalidArgumentException
{
    public static function because(string $translationKey): self
    {
        return new self($translationKey);
    }
}
