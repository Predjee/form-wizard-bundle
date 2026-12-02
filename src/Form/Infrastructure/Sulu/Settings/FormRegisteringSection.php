<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * When a form stops taking registrations: a maximum, a closing date and the message shown then.
 *
 * @internal
 */
final readonly class FormRegisteringSection implements FormSettingsSectionInterface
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
    public function isAvailable(): bool
    {
        return true;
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

    /**
     * The switches (ADR 015) are derived from the stored values and never stored themselves.
     */
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $availability = $form->getAvailabilitySettings();

        return [
            'limitRegistrations' => $availability->getMaxRegistrations() !== null,
            'maxRegistrations' => $availability->getMaxRegistrations(),
            'closeOnDate' => $availability->getOpenUntil() !== null,
            'openUntil' => $availability->getOpenUntil()?->format('Y-m-d\TH:i:s'),
            'closedMessage' => $availability->getClosedMessage(),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $current = $form->getAvailabilitySettings();
        $max = $values->has('maxRegistrations') ? $values->int('maxRegistrations') : $current->getMaxRegistrations();
        $openUntil = $values->has('openUntil') ? $this->dateTime($values->string('openUntil')) : $current->getOpenUntil();

        $form->setAvailabilitySettings(new AvailabilitySettings(
            $values->switched('limitRegistrations', $max !== null && $max > 0 ? $max : null, 'maxRegistrations'),
            $values->switched('closeOnDate', $openUntil, 'openUntil'),
            $this->closedMessage($values, $current->getClosedMessage()),
        ));
    }

    /**
     * Shown when the form is full or closed, so it is only cleared when neither switch can close the form.
     */
    private function closedMessage(SettingsPayload $values, ?string $current): ?string
    {
        if ($values->bool('limitRegistrations') === false && $values->bool('closeOnDate') === false) {
            return null;
        }
        $message = $values->stringOr('closedMessage', $current);

        return trim(strip_tags((string) $message)) === '' ? null : $message;
    }

    private function dateTime(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new InvalidWizardDefinition(\sprintf('"%s" is not a valid date and time.', $value));
        }
    }
}
