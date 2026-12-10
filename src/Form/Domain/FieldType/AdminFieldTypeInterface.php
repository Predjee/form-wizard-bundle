<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * How editors set up a field type: its settings and its place in the form builder's palette.
 *
 * @api
 */
interface AdminFieldTypeInterface
{
    public const string CATEGORY_BASIC = 'basic';

    public const string CATEGORY_CHOICE = 'choice';

    public const string CATEGORY_PRICE = 'price';

    public const string CATEGORY_CONTENT = 'content';

    public const string CATEGORY_ADVANCED = 'advanced';

    public const array CATEGORIES = [
        self::CATEGORY_BASIC,
        self::CATEGORY_CHOICE,
        self::CATEGORY_PRICE,
        self::CATEGORY_CONTENT,
        self::CATEGORY_ADVANCED,
    ];

    /**
     * @return array<int, array<string, mixed>> Sulu property configurations of the field's settings
     */
    public function getSuluProperties(): array;

    /**
     * Sulu admin icon name, such as `su-envelope`.
     */
    public function getAdminIcon(): string;

    /**
     * One of the `CATEGORY_*` constants; any other value is listed under *Advanced*.
     */
    public function getAdminCategory(): string;
}
