<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin;

/**
 * @internal
 */
final class OrderingAdminKeys
{
    /**
     * For every form, so apart from the payment context that object permissions narrow per form.
     */
    public const string SHOP_SETTINGS_SECURITY_CONTEXT = 'yiggle.hive.shop_settings';

    public const string RESOURCE_KEY_SHOP_SETTINGS = 'hive_shop_settings';

    public const string RESOURCE_KEY_INVOICES = 'hive_invoices';

    public const string FORM_SHOP_SETTINGS = 'hive_shop_settings_details';

    public const string SHOP_SETTINGS_VIEW = 'yiggle_hive.shop_settings';

    public const string NAVIGATION_SHOP_SETTINGS = 'yiggle_hive.commerce.navigation.shop_settings';

    /**
     * The shop settings are no tab of the form.
     */
    public const string OVERVIEW_TAB_SHOP_SETTINGS = 'shop_settings';

    public const string EXTRA_PAYMENT_ROUTE = 'hive_extra_payment_refund';

    private function __construct()
    {
    }
}
