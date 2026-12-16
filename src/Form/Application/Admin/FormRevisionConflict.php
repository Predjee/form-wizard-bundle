<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * It would overwrite another editor's changes.
 *
 * @internal
 */
final class FormRevisionConflict extends \RuntimeException
{
    public static function for(string $uuid, int $expected, int $actual): self
    {
        return new self(\sprintf('Form "%s" is at revision %d, the save started from revision %d.', $uuid, $actual, $expected));
    }
}
