<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * Registers a field type, or a part of one, under its key, e.g. `#[AsFieldType('rating')]`. The class is tagged for
 * every interface it implements that carries `#[FieldTypePart]`. The key is stored with the submitted answers, so it
 * must not change once forms use it.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsFieldType
{
    public const string TAG = 'yiggle_hive.field_type_handler';

    public function __construct(
        public string $key,
    ) {
    }
}
