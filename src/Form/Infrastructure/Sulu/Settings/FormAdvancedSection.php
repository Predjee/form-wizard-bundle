<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\RenderVariant;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;

/**
 * Rarely changed presentation settings.
 *
 * @internal
 */
final readonly class FormAdvancedSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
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
        $section->colspan(6)->title('yiggle_hive.form.settings.advanced.title')
            ->help('yiggle_hive.form.settings.advanced.info')
            ->technical();
        $section->singleSelect('renderVariant', 'yiggle_hive.form.render_variant')
            ->choicesFrom(RenderVariantProviderValuesProvider::class);
        $section->text('submitLabel', 'yiggle_hive.form.submit_label');
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        return [
            'renderVariant' => $form->getRenderVariant()->value,
            'submitLabel' => $form->getCompletionMessages()->getSubmitLabel(),
        ];
    }

    #[\Override]
    public function summary(FormInterface $form): SettingsSummary
    {
        $button = trim($form->getCompletionMessages()->getSubmitLabel() ?? '');

        return new SettingsSummary('yiggle_hive.form.settings.advanced.summary', [
            'variant' => $form->getRenderVariant()->value,
            'button' => $button === '' ? 'standard' : 'own',
            'label' => $button,
        ]);
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $variant = $values->string('renderVariant');
        if ($variant !== null) {
            $form->setRenderVariant(RenderVariant::tryFrom($variant)
                ?? throw new InvalidFormDefinition(\sprintf('"%s" is not a form layout.', $variant), property: 'renderVariant'));
        }
        if ($values->has('submitLabel')) {
            $form->setCompletionMessages($form->getCompletionMessages()->withSubmitLabel($values->string('submitLabel')));
        }
    }
}
