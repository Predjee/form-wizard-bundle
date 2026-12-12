<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

/**
 * Typed read access to a field's configuration as the Sulu admin stores it. Every getter tolerates missing
 * keys and wrong types (the JSON is edited by people), so handlers never repeat `$config['x'] ?? …` casts.
 *
 * @phpstan-type Option array{label: string, value: string, price: mixed, capacity: mixed, conditions: mixed, priceMinor: int|null, taxCategory: string|null, supplyKind: string|null, itemReference: string|null}
 *
 * @internal
 */
final readonly class FieldConfig
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(
        private array $values,
    ) {
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function of(array $values): self
    {
        return new self($values);
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]) && $this->values[$key] !== '';
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? null;

        return \is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->string($key);

        return trim($value) === '' ? null : $value;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (float) $value : $default;
    }

    public function nullableFloat(string $key): ?float
    {
        $value = $this->values[$key] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->values[$key] ?? null;

        return match (true) {
            \is_bool($value) => $value,
            $value === 1, $value === '1', $value === 'true' => true,
            $value === 0, $value === '0', $value === 'false' => false,
            default => $default,
        };
    }

    /**
     * Options of a choice field, without entries that have no label or value. Options from an option source also
     * carry their price in minor units, tax category, supply kind and item reference.
     *
     * @return list<Option>
     */
    public function options(): array
    {
        $options = [];
        foreach (\is_array($this->values['options'] ?? null) ? $this->values['options'] : [] as $option) {
            if (\is_array($option) && isset($option['label'], $option['value']) && \is_scalar($option['label']) && \is_scalar($option['value'])) {
                $options[] = [
                    'label' => (string) $option['label'],
                    'value' => (string) $option['value'],
                    'price' => $option['price'] ?? null,
                    'capacity' => $option['capacity'] ?? null,
                    'conditions' => $option['conditions'] ?? null,
                    'priceMinor' => \is_int($option['priceMinor'] ?? null) && $option['priceMinor'] >= 0 ? $option['priceMinor'] : null,
                    'taxCategory' => \is_string($option['taxCategory'] ?? null) ? $option['taxCategory'] : null,
                    'supplyKind' => \is_string($option['supplyKind'] ?? null) ? $option['supplyKind'] : null,
                    'itemReference' => \is_string($option['itemReference'] ?? null) ? $option['itemReference'] : null,
                ];
            }
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $values = $this->values[$key] ?? null;

        return \is_array($values) ? array_values(array_map(strval(...), array_filter($values, \is_scalar(...)))) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
