<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;

/**
 * Aliases of the admin keys that now live in their context (`<Context>\Application\Admin`).
 *
 * @internal
 */
final class FormWizardKeys
{
    public const string SECURITY_CONTEXT = FormAdminPermissions::SECURITY_CONTEXT;

    public const string SUBMISSIONS_SECURITY_CONTEXT = SubmissionAdminKeys::SECURITY_CONTEXT;

    public const string PROCESSING_SECURITY_CONTEXT = ProcessingAdminKeys::SECURITY_CONTEXT;

    public const string RESOURCE_KEY_FORMS = FormAdminKeys::RESOURCE_KEY;

    public const string LIST_KEY_FORMS = FormAdminKeys::LIST_KEY;

    public const string RESOURCE_KEY_FAILED_MESSAGES = ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES;

    public const string LIST_KEY_FAILED_MESSAGES = ProcessingAdminKeys::LIST_KEY_FAILED_MESSAGES;

    public const string RESOURCE_KEY_UNCONFIRMED = ProcessingAdminKeys::RESOURCE_KEY_UNCONFIRMED;

    public const string LIST_KEY_UNCONFIRMED = ProcessingAdminKeys::LIST_KEY_UNCONFIRMED;

    public const string RESOURCE_KEY_SUBMISSIONS = SubmissionAdminKeys::RESOURCE_KEY;

    public const string LIST_KEY_SUBMISSIONS = SubmissionAdminKeys::LIST_KEY;

    public const string PROCESSING_VIEW = ProcessingAdminKeys::VIEW;

    public const string PROCESSING_OVERVIEW_VIEW_TYPE = ProcessingAdminKeys::OVERVIEW_VIEW_TYPE;

    public const string ROOT_VIEW = FormAdminKeys::ROOT_VIEW;

    public const string LIST_VIEW = FormAdminKeys::LIST_VIEW;

    public const string ADD_VIEW = FormAdminKeys::ADD_VIEW;

    public const string EDIT_VIEW = FormAdminKeys::EDIT_VIEW;

    public const string FORM_DETAILS = FormAdminKeys::FORM_DETAILS;

    public const string FORM_STEPS = FormAdminKeys::FORM_STEPS;

    public const string FORM_EMAIL = FormAdminKeys::FORM_EMAIL;

    public const string RESOURCE_KEY_WEBHOOK_ATTEMPTS = WebhookAdminKeys::RESOURCE_KEY_ATTEMPTS;

    public const string LIST_KEY_WEBHOOK_ATTEMPTS = WebhookAdminKeys::LIST_KEY_ATTEMPTS;
}
