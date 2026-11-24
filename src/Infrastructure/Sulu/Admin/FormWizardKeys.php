<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;

final class FormWizardKeys
{
    public const string SECURITY_CONTEXT = FormAdminPermissions::SECURITY_CONTEXT;

    public const string SUBMISSIONS_SECURITY_CONTEXT = SubmissionAdminKeys::SECURITY_CONTEXT;

    public const string PROCESSING_SECURITY_CONTEXT = ProcessingAdminKeys::SECURITY_CONTEXT;

    public const string RESOURCE_KEY_FORMS = 'fw_forms';

    public const string LIST_KEY_FORMS = 'fw_forms_list';

    public const string RESOURCE_KEY_FAILED_MESSAGES = ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES;

    public const string LIST_KEY_FAILED_MESSAGES = ProcessingAdminKeys::LIST_KEY_FAILED_MESSAGES;

    public const string RESOURCE_KEY_UNCONFIRMED = ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED;

    public const string LIST_KEY_UNCONFIRMED = ProcessingAdminKeys::LIST_KEY_UNCONFIRMED;

    public const string RESOURCE_KEY_SUBMISSIONS = SubmissionAdminKeys::RESOURCE_KEY;

    public const string LIST_KEY_SUBMISSIONS = SubmissionAdminKeys::LIST_KEY;

    public const string PROCESSING_VIEW = 'yiggle_form_wizard.processing';

    public const string PROCESSING_OVERVIEW_VIEW_TYPE = 'yiggle_form_wizard.processing_overview';

    public const string ROOT_VIEW = 'yiggle_form_wizard.root';

    public const string LIST_VIEW = 'yiggle_form_wizard.forms_list';

    public const string ADD_VIEW = 'yiggle_form_wizard.form_add';

    public const string EDIT_VIEW = 'yiggle_form_wizard.form_edit';

    public const string FORM_DETAILS = 'fw_form_details';

    public const string FORM_STEPS = 'fw_form_steps';

    public const string FORM_EMAIL = 'fw_form_email';

    public const string RESOURCE_KEY_WEBHOOK_ATTEMPTS = WebhookAdminKeys::RESOURCE_KEY_ATTEMPTS;

    public const string LIST_KEY_WEBHOOK_ATTEMPTS = WebhookAdminKeys::LIST_KEY_ATTEMPTS;

    public const string RESOURCE_KEY_DISCOUNT_CODES = 'fw_discount_codes';

    public const string LIST_KEY_DISCOUNT_CODES = 'fw_discount_codes_list';

    public const string FORM_DISCOUNT_CODE = 'fw_discount_code_details';

    public const string DISCOUNT_LIST_VIEW = 'yiggle_form_wizard.discount_codes_list';

    public const string DISCOUNT_ADD_VIEW = 'yiggle_form_wizard.discount_code_add';

    public const string DISCOUNT_EDIT_VIEW = 'yiggle_form_wizard.discount_code_edit';
}
