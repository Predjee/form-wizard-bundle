<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * Sulu navigation, view and metadata keys of the form admin. Other contexts hang their tabs and navigation entries
 * onto these.
 *
 * @internal
 */
final class FormAdminKeys
{
    /**
     * Shared parent menu item; every context adds its own sub item.
     */
    public const string NAVIGATION_ITEM = 'yiggle_form_wizard.form.navigation.forms';

    public const string NAVIGATION_MANAGE = 'yiggle_form_wizard.form.navigation.manage';

    public const string RESOURCE_KEY = 'fw_forms';

    public const string LIST_KEY = 'fw_forms_list';

    public const string FORM_DETAILS = 'fw_form_details';

    public const string FORM_STEPS = 'fw_form_steps';

    public const string FORM_EMAIL = 'fw_form_email';

    public const string ROOT_VIEW = 'yiggle_form_wizard.root';

    public const string LIST_VIEW = 'yiggle_form_wizard.forms_list';

    public const string ADD_VIEW = 'yiggle_form_wizard.form_add';

    public const string EDIT_VIEW = 'yiggle_form_wizard.form_edit';

    private function __construct()
    {
    }
}
