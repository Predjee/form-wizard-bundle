<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;

/**
 * Title, publication and language of a form.
 *
 * @internal
 */
final readonly class FormGeneralSection implements FormSettingsSectionInterface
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
    public function isAvailable(): bool
    {
        return true;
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

    /**
     * The title is part of every form payload and stays with the form editor's input.
     */
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'published' => $form->isPublished(),
            'enabled' => $form->isEnabled(),
            'locale' => $form->getLocale() ?? FormLocaleValuesProvider::DEFAULT,
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $form->setPublished($values->bool('published') ?? $form->isPublished());
        $form->setEnabled($values->bool('enabled') ?? $form->isEnabled());
        $form->setLocale($this->locale($values->string('locale'), $form->getLocale()));
    }

    /**
     * "default" (or empty) follows the application's default locale.
     */
    private function locale(?string $choice, ?string $current): ?string
    {
        return match (true) {
            $choice === null => $current,
            $choice === FormLocaleValuesProvider::DEFAULT, trim($choice) === '' => null,
            preg_match('/^[a-z]{2,3}(?:_[a-z0-9]{2,8})*$/i', $choice) === 1 => $choice,
            default => throw new InvalidWizardDefinition(\sprintf('"%s" is not a language.', $choice)),
        };
    }
}
