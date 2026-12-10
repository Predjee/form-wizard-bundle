<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\Application\Admin;

/**
 * Sulu view, list and metadata keys of the discount code admin.
 *
 * @internal
 */
final class DiscountAdminKeys
{
    public const string RESOURCE_KEY_DISCOUNT_CODES = 'hive_discount_codes';

    public const string FORM_DISCOUNT_CODE = 'hive_discount_code_details';

    public const string DISCOUNT_LIST_VIEW = 'yiggle_hive.discount_codes_list';

    /**
     * The former address of the list as a tab under *Forms*; forwards to the list.
     */
    public const string LEGACY_DISCOUNT_LIST_VIEW = 'yiggle_hive.discount_codes_list.legacy';

    public const string DISCOUNT_ADD_VIEW = 'yiggle_hive.discount_code_add';

    public const string DISCOUNT_EDIT_VIEW = 'yiggle_hive.discount_code_edit';

    public const string RESOURCE_KEY_DISCOUNT_SERIES = 'hive_discount_code_series';

    /**
     * The one list of single codes and code series.
     */
    public const string RESOURCE_KEY_DISCOUNTS = 'hive_discounts';

    public const string LIST_KEY_DISCOUNTS = 'hive_discounts_list';

    /**
     * Asks which kind of discount to add, then opens its add view.
     */
    public const string DISCOUNT_KIND_VIEW = 'yiggle_hive.discount_kind';

    /**
     * Opens a row of the list in the details view of its kind.
     */
    public const string DISCOUNT_OPEN_VIEW = 'yiggle_hive.discount_open';

    public const string LIST_KEY_SERIES_CODES = 'hive_discount_series_codes_list';

    public const string FORM_DISCOUNT_SERIES_ADD = 'hive_discount_code_series_add';

    public const string FORM_DISCOUNT_SERIES = 'hive_discount_code_series_details';

    public const string FORM_SERIES_CODE = 'hive_discount_series_code_details';

    public const string SERIES_LIST_VIEW = 'yiggle_hive.discount_code_series_list';

    public const string SERIES_ADD_VIEW = 'yiggle_hive.discount_code_series_add';

    public const string SERIES_EDIT_VIEW = 'yiggle_hive.discount_code_series_edit';

    public const string SERIES_CODE_EDIT_VIEW = 'yiggle_hive.discount_series_code_edit';

    public const string DOWNLOAD_CODES_ACTION = 'yiggle_hive.download_codes';

    public const string NAVIGATION_DISCOUNT_CODES = 'yiggle_hive.commerce.navigation.discount_codes';

    private function __construct()
    {
    }
}
