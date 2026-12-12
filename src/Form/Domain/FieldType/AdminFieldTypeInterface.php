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
     * Key of a setting's property configuration naming the part it belongs to by the part's tag (see
     * `FieldTypePart`). The settings screen leaves the setting out where no such part is registered for the field type.
     */
    public const string PART = 'part';

    /**
     * Property type of an amount of money, as a decimal (`12.5` for € 12,50): the form builder shows it with the
     * form's currency.
     */
    public const string MONEY_TYPE = 'hive_money';

    /**
     * @return array<int, array<string, mixed>> Sulu property configurations of the field's settings; a setting
     *                                           of an optional part carries `self::PART`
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
