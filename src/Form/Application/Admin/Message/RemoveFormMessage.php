<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Message;

/**
 * Removing an unknown form is a no-op.
 *
 * @internal
 */
final readonly class RemoveFormMessage
{
    public function __construct(
        public string $uuid,
    ) {
    }
}
