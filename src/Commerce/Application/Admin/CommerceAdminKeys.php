<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin;

use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;

/**
 * Sulu view and metadata keys of the discount code admin, the shop settings and the payment tab of a form.
 *
 * @internal
 */
final class CommerceAdminKeys
{
    /**
     * The payment tab of a form and the discount codes (ADR 006, "permissions per task").
     */
    public const string SECURITY_CONTEXT = 'yiggle.hive.payment';

    /**
     * The shop settings: bank account, VAT status, tax rates and invoice numbering for every form, so apart from the
     * payment context that object permissions narrow per form.
     */
    public const string SHOP_SETTINGS_SECURITY_CONTEXT = 'yiggle.hive.shop_settings';

    public const string RESOURCE_KEY_DISCOUNT_CODES = 'hive_discount_codes';

    public const string FORM_DISCOUNT_CODE = 'hive_discount_code_details';

    public const string DISCOUNT_LIST_VIEW = 'yiggle_hive.discount_codes_list';

    /**
     * The address of the list when it was a tab under *Forms* (before FW-1017d); forwards to the list.
     */
    public const string LEGACY_DISCOUNT_LIST_VIEW = 'yiggle_hive.discount_codes_list.legacy';

    public const string DISCOUNT_ADD_VIEW = 'yiggle_hive.discount_code_add';

    public const string DISCOUNT_EDIT_VIEW = 'yiggle_hive.discount_code_edit';

    public const string RESOURCE_KEY_DISCOUNT_SERIES = 'hive_discount_code_series';

    /**
     * The one list of single codes and code series (FW-1018).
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

    public const string PAYMENT_VIEW = FormAdminKeys::EDIT_VIEW . '.payment';

    public const string RESOURCE_KEY_SHOP_SETTINGS = 'hive_shop_settings';

    public const string RESOURCE_KEY_INVOICES = 'hive_invoices';

    public const string FORM_SHOP_SETTINGS = 'hive_shop_settings_details';

    public const string SHOP_SETTINGS_VIEW = 'yiggle_hive.shop_settings';

    public const string NAVIGATION_SHOP_SETTINGS = 'yiggle_hive.commerce.navigation.shop_settings';

    public const string NAVIGATION_DISCOUNT_CODES = 'yiggle_hive.commerce.navigation.discount_codes';

    /**
     * Tab key of an overview warning fixed in the shop settings, which is no tab of the form.
     */
    public const string OVERVIEW_TAB_SHOP_SETTINGS = 'shop_settings';

    private function __construct()
    {
    }
}
