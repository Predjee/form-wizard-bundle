<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * Marks an interface as a part of a field type: `#[AsFieldType('key')]` tags a class that implements it with this
 * tag and the key, so a context can add parts the core does not know.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class FieldTypePart
{
    public function __construct(
        public string $tag,
    ) {
    }
}
