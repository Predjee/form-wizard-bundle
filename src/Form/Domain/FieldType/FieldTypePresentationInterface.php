<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

/**
 * Optional presentation of a field type in the visual form builder palette. A handler without it is listed under
 * "Advanced" with a default icon.
 *
 * @api
 */
interface FieldTypePresentationInterface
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
     * A Sulu admin icon name, such as `su-envelope`.
     */
    public function getAdminIcon(): string;

    /**
     * One of the `CATEGORY_*` constants; any other value is listed under "Advanced".
     */
    public function getAdminCategory(): string;
}
