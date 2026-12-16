<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

/**
 * The message is an `admin` translation key.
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
