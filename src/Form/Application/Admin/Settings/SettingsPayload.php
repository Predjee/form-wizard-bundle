<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;

/**
 * Typed access to the raw admin payload a settings section writes from. A key that is missing or null reads as
 * null; a value of the wrong type is rejected, as the request is never trusted.
 *
 * @internal
 */
final readonly class SettingsPayload
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private array $payload,
    ) {
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->payload);
    }

    public function string(string $key): ?string
    {
        $value = $this->payload[$key] ?? null;

        return $value === null || \is_string($value) ? $value : throw $this->invalid($key);
    }

    /**
     * The sent text, null when it was cleared, or the stored text when the key is missing.
     */
    public function stringOr(string $key, ?string $current): ?string
    {
        return $this->has($key) ? $this->string($key) : $current;
    }

    public function bool(string $key): ?bool
    {
        $value = $this->payload[$key] ?? null;

        return $value === null || \is_bool($value) ? $value : throw $this->invalid($key);
    }

    public function int(string $key): ?int
    {
        $value = $this->payload[$key] ?? null;

        return $value === null || \is_int($value) ? $value : throw $this->invalid($key);
    }

    /**
     * Sulu's single select sends numeric choices as numbers and the others as strings.
     */
    public function intOrString(string $key): int|string|null
    {
        $value = $this->payload[$key] ?? null;

        return $value === null || \is_int($value) || \is_string($value) ? $value : throw $this->invalid($key);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function object(string $key): ?array
    {
        $value = $this->payload[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (! \is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->invalid($key);
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function rows(string $key): ?array
    {
        $value = $this->payload[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (! \is_array($value) || ! array_is_list($value)) {
            throw $this->invalid($key);
        }

        $rows = [];
        foreach ($value as $row) {
            if (! \is_array($row) || ($row !== [] && array_is_list($row))) {
                throw $this->invalid($key);
            }
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * A value behind an admin switch (ADR 015): a switch that is off clears it, one that is on needs it, and a payload
     * without the switch keeps the value as given.
     *
     * @template T
     * @param T|null $value
     * @return T|null
     */
    public function switched(string $switchKey, mixed $value, string $property): mixed
    {
        $switch = $this->bool($switchKey);
        if ($switch === false) {
            return null;
        }
        if ($switch === true && $value === null) {
            throw InvalidWizardDefinition::forSetting($property, \sprintf('yiggle_form_wizard.form.switch_errors.%s', $property));
        }

        return $value;
    }

    private function invalid(string $key): InvalidWizardDefinition
    {
        return new InvalidWizardDefinition(\sprintf('The setting "%s" has a value of the wrong type.', $key));
    }
}
