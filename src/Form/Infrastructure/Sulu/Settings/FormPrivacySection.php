<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * How long submissions are kept and whether the form asks for a captcha.
 *
 * @internal
 */
final readonly class FormPrivacySection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'form.privacy';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['retentionMonths', 'captchaEnabled'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 400;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.settings.privacy.title')
            ->help('yiggle_form_wizard.form.settings.privacy.info');
        $section->singleSelect('retentionMonths', 'yiggle_form_wizard.submission.retention.title')->colspan(6)
            ->help('yiggle_form_wizard.submission.retention.info')
            ->defaultValue(12)
            ->choices([
                'default' => 'yiggle_form_wizard.submission.retention.default',
                3 => 'yiggle_form_wizard.submission.retention.m3',
                6 => 'yiggle_form_wizard.submission.retention.m6',
                12 => 'yiggle_form_wizard.submission.retention.m12',
                24 => 'yiggle_form_wizard.submission.retention.m24',
                0 => 'yiggle_form_wizard.submission.retention.forever',
            ]);
        $section->checkbox('captchaEnabled', 'yiggle_form_wizard.form.captcha')->colspan(6)
            ->help('yiggle_form_wizard.form.captcha_info');
    }
}
