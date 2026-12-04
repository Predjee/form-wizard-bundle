<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;

/**
 * Title, status (draft or online) and language of a form.
 *
 * @internal
 */
final readonly class FormGeneralSection implements FormSettingsSectionInterface
{
    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_ONLINE = 'online';

    #[\Override]
    public static function key(): string
    {
        return 'form.general';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        // `published` and `enabled` stay accepted on write for API clients from before the status (FW-952).
        return ['title', 'status', 'published', 'enabled', 'locale'];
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
        $section->singleSelect('status', 'yiggle_form_wizard.form.status')->colspan(4)
            ->help('yiggle_form_wizard.form.status_info')
            ->defaultValue(self::STATUS_DRAFT)
            ->choices([
                self::STATUS_DRAFT => 'yiggle_form_wizard.form.status_draft',
                self::STATUS_ONLINE => 'yiggle_form_wizard.form.status_online',
            ]);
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
            'status' => $form->isPublished() ? self::STATUS_ONLINE : self::STATUS_DRAFT,
            'locale' => $form->getLocale() ?? FormLocaleValuesProvider::DEFAULT,
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $status = $values->string('status');
        $published = $values->bool('published');
        $online = $this->published($status, $published, $form->isPublished());
        if ($online && ($status !== null || $published !== null) && ! $this->hasQuestions($form)) {
            throw InvalidWizardDefinition::forSetting('status', 'yiggle_form_wizard.form.status_needs_questions');
        }

        $form->setPublished($online);
        $enabled = $values->bool('enabled');
        if ($enabled !== null) {
            $form->setEnabled($enabled);
        }
        $form->setLocale($this->locale($values->string('locale'), $form->getLocale()));
    }

    private function published(?string $status, ?bool $published, bool $current): bool
    {
        return match ($status) {
            self::STATUS_ONLINE => true,
            self::STATUS_DRAFT => false,
            null => $published ?? $current,
            default => throw new InvalidWizardDefinition(\sprintf('"%s" is not a status.', $status), property: 'status'),
        };
    }

    private function hasQuestions(WizardFormInterface $form): bool
    {
        return array_any($form->getOrderedSteps(), static fn (WizardStep $step): bool => $step->getStepFields() !== []);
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
