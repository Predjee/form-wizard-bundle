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

    /**
     * Every part registered under a key also carries this tag, so the core knows which parts a field type has.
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
