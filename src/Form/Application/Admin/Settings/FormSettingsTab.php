<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

/**
 * The form settings tabs that sections can be placed on. Each tab is served under the Sulu form key
 * `fw_form_<tab>`.
 *
 * @api
 */
final class FormSettingsTab
{
    public const string SETTINGS = 'settings';

    public const string EMAILS = 'emails';

    public const string PAYMENT = 'payment';

    /**
     * @deprecated since 1.0, the webhooks are a section of the settings tab (FW-953); removed in 2.0.
     */
    public const string INTEGRATIONS = 'integrations';

    private const string FORM_KEY_PREFIX = 'fw_form_';

    private function __construct()
    {
    }

    public static function formKey(string $tab): string
    {
        return self::FORM_KEY_PREFIX . $tab;
    }

    public static function fromFormKey(string $formKey): ?string
    {
        if (! str_starts_with($formKey, self::FORM_KEY_PREFIX)) {
            return null;
        }

        $tab = substr($formKey, \strlen(self::FORM_KEY_PREFIX));

        return $tab === '' ? null : $tab;
    }
}
