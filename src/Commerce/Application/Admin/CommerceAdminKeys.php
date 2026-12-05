<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;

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
    public const string SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_payment';

    public const string RESOURCE_KEY_DISCOUNT_CODES = 'fw_discount_codes';

    public const string LIST_KEY_DISCOUNT_CODES = 'fw_discount_codes_list';

    public const string FORM_DISCOUNT_CODE = 'fw_discount_code_details';

    public const string DISCOUNT_LIST_VIEW = 'yiggle_form_wizard.discount_codes_list';

    public const string DISCOUNT_ADD_VIEW = 'yiggle_form_wizard.discount_code_add';

    public const string DISCOUNT_EDIT_VIEW = 'yiggle_form_wizard.discount_code_edit';

    public const string RESOURCE_KEY_DISCOUNT_SERIES = 'fw_discount_code_series';

    public const string LIST_KEY_DISCOUNT_SERIES = 'fw_discount_code_series_list';

    public const string LIST_KEY_SERIES_CODES = 'fw_discount_series_codes_list';

    public const string FORM_DISCOUNT_SERIES_ADD = 'fw_discount_code_series_add';

    public const string FORM_DISCOUNT_SERIES = 'fw_discount_code_series_details';

    public const string FORM_SERIES_CODE = 'fw_discount_series_code_details';

    public const string SERIES_LIST_VIEW = 'yiggle_form_wizard.discount_code_series_list';

    public const string SERIES_ADD_VIEW = 'yiggle_form_wizard.discount_code_series_add';

    public const string SERIES_EDIT_VIEW = 'yiggle_form_wizard.discount_code_series_edit';

    public const string SERIES_CODE_EDIT_VIEW = 'yiggle_form_wizard.discount_series_code_edit';

    public const string DOWNLOAD_CODES_ACTION = 'yiggle_form_wizard.download_codes';

    public const string PAYMENT_VIEW = FormAdminKeys::EDIT_VIEW . '.payment';

    public const string RESOURCE_KEY_SHOP_SETTINGS = 'fw_shop_settings';

    public const string RESOURCE_KEY_INVOICES = 'fw_invoices';

    public const string FORM_SHOP_SETTINGS = 'fw_shop_settings_details';

    public const string SHOP_SETTINGS_VIEW = 'yiggle_form_wizard.shop_settings';

    public const string NAVIGATION_SHOP_SETTINGS = 'yiggle_form_wizard.commerce.navigation.shop_settings';

    /**
     * Tab key of an overview warning fixed in the shop settings, which is no tab of the form.
     */
    public const string OVERVIEW_TAB_SHOP_SETTINGS = 'shop_settings';

    private function __construct()
    {
    }
}
