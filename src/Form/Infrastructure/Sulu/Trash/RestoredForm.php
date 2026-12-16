<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Trash;

/**
 * Only what the restore configuration maps to the edit view, instead of the whole form with steps and fields.
 *
 * @internal
 */
final readonly class RestoredForm
{
    public function __construct(
        public string $id,
    ) {
    }
}
