<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * What a visitor sees after sending: a thank-you text, a redirect or a summary.
 *
 * @internal
 */
final readonly class FormAfterSendingSection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'form.after_sending';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['successTitle', 'successText', 'redirectAfterSending', 'successLink', 'showSummary'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 300;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.settings.after_sending.title')
            ->help('yiggle_form_wizard.form.settings.after_sending.info');
        $section->text('successTitle', 'yiggle_form_wizard.form.success_title');
        $section->richText('successText', 'yiggle_form_wizard.form.success_text')->param('enable_all', true);
        $section->switch('redirectAfterSending', 'yiggle_form_wizard.form.switches.redirect_after_sending')
            ->help('yiggle_form_wizard.form.switches.redirect_after_sending_info');
        $section->link('successLink', 'yiggle_form_wizard.form.success_link')->visibleWhen('redirectAfterSending');
        $section->checkbox('showSummary', 'yiggle_form_wizard.form.show_summary')->colspan(6)
            ->help('yiggle_form_wizard.form.show_summary_final_step');
    }
}
