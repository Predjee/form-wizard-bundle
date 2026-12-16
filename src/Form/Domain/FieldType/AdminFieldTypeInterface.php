<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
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
     * Names the part a setting belongs to by the part's tag (see `FieldTypePart`); the settings screen leaves the
     * setting out where that part is not registered.
     */
    public const string PART = 'part';

    /**
     * A decimal (`12.5` for € 12,50) the form builder shows with the form's currency.
     */
    public const string MONEY_TYPE = 'hive_money';

    /**
     * @return array<int, array<string, mixed>> Sulu property configurations of the field's settings; a setting
     *                                           of an optional part carries `self::PART`
     */
    public function getSuluProperties(): array;

    /**
     * Such as `su-envelope`.
     */
    public function getAdminIcon(): string;

    /**
     * Any value other than a `CATEGORY_*` constant is listed under *Advanced*.
     */
    public function getAdminCategory(): string;
}
