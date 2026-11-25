<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin;

/**
 * Sulu view and metadata keys of the discount code admin.
 *
 * @internal
 */
final class CommerceAdminKeys
{
    public const string RESOURCE_KEY_DISCOUNT_CODES = 'fw_discount_codes';

    public const string LIST_KEY_DISCOUNT_CODES = 'fw_discount_codes_list';

    public const string FORM_DISCOUNT_CODE = 'fw_discount_code_details';

    public const string DISCOUNT_LIST_VIEW = 'yiggle_form_wizard.discount_codes_list';

    public const string DISCOUNT_ADD_VIEW = 'yiggle_form_wizard.discount_code_add';

    public const string DISCOUNT_EDIT_VIEW = 'yiggle_form_wizard.discount_code_edit';

    private function __construct()
    {
    }
}
