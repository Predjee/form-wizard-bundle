<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * The class is tagged for every interface it implements that carries `#[FieldTypePart]`. The key is stored with the
 * answers, so it must not change once forms use it.
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsFieldType
{
    public const string TAG = 'yiggle_hive.field_type_handler';

    /**
     * So the core knows which parts a field type has.
     */
    public const string PART_TAG = 'yiggle_hive.field_type_part';

    public function __construct(
        public string $key,
    ) {
    }

    /**
     * @internal
     */
    public static function partId(string $tag, string $key): string
    {
        return $tag . ' ' . $key;
    }
}
