<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;

/**
 * Rarely changed presentation settings.
 *
 * @internal
 */
final readonly class FormAdvancedSection extends FormSettingsMapperSection
{
    #[\Override]
    public static function key(): string
    {
        return 'form.advanced';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['renderVariant', 'submitLabel'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 500;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.settings.advanced.title')
            ->help('yiggle_form_wizard.form.settings.advanced.info');
        $section->singleSelect('renderVariant', 'yiggle_form_wizard.form.render_variant')->colspan(6)
            ->choicesFrom(RenderVariantProviderValuesProvider::class);
        $section->text('submitLabel', 'yiggle_form_wizard.form.submit_label')->colspan(6);
    }
}
