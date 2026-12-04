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

    /**
     * Title-only form of the add view; the other settings follow once the form exists (ADR 015).
     */
    public const string FORM_ADD = 'fw_form_add';

    public const string FORM_STEPS = 'fw_form_steps';

    public const string ROOT_VIEW = 'yiggle_form_wizard.root';

    public const string LIST_VIEW = 'yiggle_form_wizard.forms_list';

    public const string ADD_VIEW = 'yiggle_form_wizard.form_add';

    public const string EDIT_VIEW = 'yiggle_form_wizard.form_edit';

    public const string SETTINGS_VIEW = self::EDIT_VIEW . '.details';

    public const string OVERVIEW_VIEW = self::EDIT_VIEW . '.overview';

    /**
     * Admin JavaScript view type of the overview tab.
     */
    public const string OVERVIEW_VIEW_TYPE = 'yiggle_form_wizard.form_overview';

    /**
     * Tab order of the form tabs (ADR 015): the lowest one opens first. Gaps leave room for host tabs.
     */
    public const int TAB_OVERVIEW = 512;

    public const int TAB_STEPS = 1024;

    public const int TAB_SETTINGS = 2048;

    public const int TAB_EMAILS = 3072;

    public const int TAB_PAYMENT = 3584;

    public const int TAB_SUBMISSIONS = 5120;

    public const int TAB_INSIGHTS = 6144;

    public const int TAB_PERMISSIONS = 7168;

    private function __construct()
    {
    }
}
