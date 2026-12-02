<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;

/**
 * Title, publication and language of a form.
 *
 * @internal
 */
final readonly class FormGeneralSection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'form.general';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['title', 'published', 'enabled', 'locale'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 100;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.settings.general.title')
            ->help('yiggle_form_wizard.form.settings.general.info');
        $section->text('title', 'yiggle_form_wizard.form.title')->required()->colspan(8);
        $section->checkbox('published', 'yiggle_form_wizard.form.published')->colspan(4)
            ->help('yiggle_form_wizard.form.published_info');
        $section->checkbox('enabled', 'yiggle_form_wizard.form.enabled')->colspan(4);
        $section->singleSelect('locale', 'yiggle_form_wizard.form.locale')->colspan(8)
            ->help('yiggle_form_wizard.form.locale_info')
            ->defaultValue(FormLocaleValuesProvider::DEFAULT)
            ->choicesFrom(FormLocaleValuesProvider::class);
    }
}
