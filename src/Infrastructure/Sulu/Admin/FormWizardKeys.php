<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin;

final class FormWizardKeys
{
    public const string SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard';

    public const string SUBMISSIONS_SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_submissions';

    public const string REPORTS_SECURITY_CONTEXT = 'yiggle.dynamic_form_wizard_reports';

    public const string RESOURCE_KEY_FORMS = 'fw_forms';

    public const string LIST_KEY_FORMS = 'fw_forms_list';

    public const string RESOURCE_KEY_REPORTS = 'fw_form_reports';

    public const string LIST_KEY_REPORTS = 'fw_form_reports_list';

    public const string RESOURCE_KEY_REPORT_ROWS = 'fw_form_report_rows';

    public const string LIST_KEY_REPORT_ROWS = 'fw_form_report_rows';

    public const string RESOURCE_KEY_SUBMISSIONS = 'fw_submissions';

    public const string LIST_KEY_SUBMISSIONS = 'fw_submissions_list';

    public const string REPORTS_LIST_VIEW = 'yiggle_form_wizard.reports_list';

    public const string REPORT_VIEW = 'yiggle_form_wizard.report';

    public const string ROOT_VIEW = 'yiggle_form_wizard.root';

    public const string LIST_VIEW = 'yiggle_form_wizard.forms_list';

    public const string ADD_VIEW = 'yiggle_form_wizard.form_add';

    public const string EDIT_VIEW = 'yiggle_form_wizard.form_edit';

    public const string FORM_DETAILS = 'fw_form_details';

    public const string FORM_STEPS = 'fw_form_steps';

    public const string FORM_EMAIL = 'fw_form_email';
}
