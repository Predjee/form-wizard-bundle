<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardRenderVariant;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;

/**
 * Rarely changed presentation settings.
 *
 * @internal
 */
final readonly class FormAdvancedSection implements FormSettingsSectionInterface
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
    public function isAvailable(): bool
    {
        return true;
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

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'renderVariant' => $form->getRenderVariant()->value,
            'submitLabel' => $form->getCompletionMessages()->getSubmitLabel(),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $variant = $values->string('renderVariant');
        if ($variant !== null) {
            $form->setRenderVariant(WizardRenderVariant::tryFrom($variant)
                ?? throw new InvalidWizardDefinition(\sprintf('"%s" is not a form layout.', $variant)));
        }
        if ($values->has('submitLabel')) {
            $form->setCompletionMessages($form->getCompletionMessages()->withSubmitLabel($values->string('submitLabel')));
        }
    }
}
