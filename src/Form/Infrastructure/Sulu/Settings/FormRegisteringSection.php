<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * When a form stops taking registrations: a maximum, a closing date and the message shown then.
 *
 * @internal
 */
final readonly class FormRegisteringSection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'form.registering';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['limitRegistrations', 'maxRegistrations', 'closeOnDate', 'openUntil', 'closedMessage'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 200;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.settings.registering.title')
            ->help('yiggle_form_wizard.form.settings.registering.info');
        $section->switch('limitRegistrations', 'yiggle_form_wizard.form.switches.limit_registrations')
            ->help('yiggle_form_wizard.form.switches.limit_registrations_info');
        $section->number('maxRegistrations', 'yiggle_form_wizard.form.max_registrations')->colspan(6)
            ->visibleWhen('limitRegistrations')
            ->help('yiggle_form_wizard.form.max_registrations_info')
            ->param('min', 1);
        $section->switch('closeOnDate', 'yiggle_form_wizard.form.switches.close_on_date')
            ->help('yiggle_form_wizard.form.switches.close_on_date_info');
        $section->dateTime('openUntil', 'yiggle_form_wizard.form.open_until')->colspan(6)
            ->visibleWhen('closeOnDate')
            ->help('yiggle_form_wizard.form.open_until_info');
        $section->richText('closedMessage', 'yiggle_form_wizard.form.closed_message')
            ->visibleWhen('limitRegistrations', 'closeOnDate')
            ->help('yiggle_form_wizard.form.closed_message_info');
    }
}
