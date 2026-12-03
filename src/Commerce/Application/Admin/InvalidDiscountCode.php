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
    /**
     * @var array<string, string|int>
     */
    public array $parameters = [];

    /**
     * @param array<string, string|int> $parameters placeholders of the message, such as `{max}`
     */
    public static function because(string $translationKey, array $parameters = []): self
    {
        $exception = new self($translationKey);
        $exception->parameters = $parameters;

        return $exception;
    }
}
