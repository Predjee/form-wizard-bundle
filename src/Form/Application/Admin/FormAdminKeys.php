<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * Other contexts hang their tabs and navigation entries onto these.
 *
 * @internal
 */
final class FormAdminKeys
{
    /**
     * Every context adds its own sub item.
     */
    public const string NAVIGATION_ITEM = 'yiggle_hive.form.navigation.forms';

    public const string NAVIGATION_MANAGE = 'yiggle_hive.form.navigation.manage';

    /**
     * Sulu shows it untranslated in *Settings > User roles*.
     */
    public const string SECURITY_GROUP = 'Yiggle Hive';

    public const string RESOURCE_KEY = 'hive_forms';

    public const string LIST_KEY = 'hive_forms_list';

    /**
     * The other settings follow once the form exists.
     */
    public const string FORM_ADD = 'hive_form_add';

    public const string FORM_STEPS = 'hive_form_steps';

    public const string LIST_VIEW = 'yiggle_hive.forms_list';

    public const string ADD_VIEW = 'yiggle_hive.form_add';

    public const string EDIT_VIEW = 'yiggle_hive.form_edit';

    public const string SETTINGS_VIEW = self::EDIT_VIEW . '.details';

    public const string OVERVIEW_VIEW = self::EDIT_VIEW . '.overview';

    public const string OVERVIEW_VIEW_TYPE = 'yiggle_hive.form_overview';

    public const string SETTINGS_DOCUMENT_VIEW_TYPE = 'yiggle_hive.settings_document';

    /**
     * The lowest opens first; gaps leave room for host tabs.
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
