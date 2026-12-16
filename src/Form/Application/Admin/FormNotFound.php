<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * @internal
 */
final class FormNotFound extends \RuntimeException
{
    public static function withUuid(string $uuid): self
    {
        return new self(\sprintf('Form "%s" not found.', $uuid));
    }
}
