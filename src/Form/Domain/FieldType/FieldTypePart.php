<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * `#[AsFieldType('key')]` tags a class implementing it with this tag and the key, so a context can add parts the core
 * does not know.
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
