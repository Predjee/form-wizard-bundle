<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\PlaceUnitValuesProvider;

/**
 * When a form stops taking registrations: a maximum, what one place is, a closing date and the message shown then.
 *
 * @internal
 */
final readonly class FormRegisteringSection implements FormSettingsSectionInterface
{
    private const string PLACE_UNIT = 'placeUnit';

    #[\Override]
    public static function key(): string
    {
        return 'form.registering';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['limitRegistrations', 'maxRegistrations', self::PLACE_UNIT, 'closeOnDate', 'openUntil', 'closedMessage'];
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
        $section->title('yiggle_hive.form.settings.registering.title')
            ->help('yiggle_hive.form.settings.registering.info');
        $section->switch('limitRegistrations', 'yiggle_hive.form.switches.limit_registrations')->colspan(6);
        $section->number('maxRegistrations', 'yiggle_hive.form.max_registrations')->colspan(6)
            ->visibleWhen('limitRegistrations')
            ->help('yiggle_hive.form.max_registrations_info')
            ->param('min', 1);
        $section->singleSelect(self::PLACE_UNIT, 'yiggle_hive.form.place_unit')->colspan(6)
            ->visibleWhen('limitRegistrations')
            ->help('yiggle_hive.form.place_unit_info')
            ->defaultValue(PlaceUnitValuesProvider::REGISTRATION)
            ->choicesFrom(PlaceUnitValuesProvider::class);
        $section->switch('closeOnDate', 'yiggle_hive.form.switches.close_on_date')->colspan(6);
        $section->dateTime('openUntil', 'yiggle_hive.form.open_until')->colspan(6)
            ->visibleWhen('closeOnDate');
        $section->richText('closedMessage', 'yiggle_hive.form.closed_message')
            ->visibleWhen('limitRegistrations', 'closeOnDate')
            ->help('yiggle_hive.form.closed_message_info');
    }

    /**
     * The switches are derived from the stored values and never stored themselves.
     */
    #[\Override]
    public function read(FormInterface $form): array
    {
        $availability = $form->getAvailabilitySettings();

        return [
            'limitRegistrations' => $availability->getMaxRegistrations() !== null,
            'maxRegistrations' => $availability->getMaxRegistrations(),
            self::PLACE_UNIT => $availability->getPlacePerRowOf() ?? PlaceUnitValuesProvider::REGISTRATION,
            'closeOnDate' => $availability->getOpenUntil() !== null,
            'openUntil' => $availability->getOpenUntil()?->format('Y-m-d\TH:i:s'),
            'closedMessage' => $availability->getClosedMessage(),
        ];
    }

    #[\Override]
    public function write(FormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $current = $form->getAvailabilitySettings();
        $max = $values->has('maxRegistrations') ? $values->int('maxRegistrations') : $current->getMaxRegistrations();
        $openUntil = $values->has('openUntil') ? $this->dateTime($values->string('openUntil')) : $current->getOpenUntil();

        $placePerRowOf = $values->has(self::PLACE_UNIT) ? $this->placePerRowOf($form, $values->string(self::PLACE_UNIT)) : $current->getPlacePerRowOf();

        $form->changeAvailability(new AvailabilitySettings(
            $values->switched('limitRegistrations', $max !== null && $max > 0 ? $max : null, 'maxRegistrations'),
            $values->switched('closeOnDate', $openUntil, 'openUntil'),
            $this->closedMessage($values, $current->getClosedMessage()),
            $values->bool('limitRegistrations') === false ? null : $placePerRowOf,
        ));
    }

    /**
     * The repeatable group whose rows are the places, or null when a registration is one.
     */
    private function placePerRowOf(FormInterface $form, ?string $unit): ?string
    {
        if ($unit === null || $unit === '' || $unit === PlaceUnitValuesProvider::REGISTRATION) {
            return null;
        }
        if (! \array_key_exists($unit, PlaceUnitValuesProvider::groups($form))) {
            throw new InvalidFormDefinition('Places can only count the entries of a repeatable group of this form.', property: self::PLACE_UNIT);
        }

        return $unit;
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
            throw new InvalidFormDefinition(\sprintf('"%s" is not a valid date and time.', $value), property: 'openUntil');
        }
    }
}
