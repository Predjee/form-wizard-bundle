<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Report;

/**
 * Counts how often each answer was given, over the answers of many submissions (keyed by step uuid).
 * A field inside a repeatable group is counted once per row, so "5 km" counts participants, not registrations.
 *
 * @internal
 */
final class AnswerTally
{
    /**
     * @var array<string, array<string, int>>
     */
    private array $answers = [];

    /**
     * @var array<string, int>
     */
    private array $rows = [];

    /**
     * @param list<ReportField> $fields
     */
    public function __construct(
        private readonly array $fields,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function add(array $data): void
    {
        $counted = [];
        foreach ($this->fields as $field) {
            $stepData = \is_array($data[$field->step] ?? null) ? $data[$field->step] : [];

            if ($field->group === null) {
                $this->countValue($field->key, $stepData[$field->field] ?? null);
                continue;
            }

            $rows = \is_array($stepData[$field->group] ?? null) ? array_values($stepData[$field->group]) : [];
            $groupKey = $field->groupKey();
            if (! isset($counted[$groupKey])) {
                $counted[$groupKey] = true;
                $this->rows[$groupKey] = ($this->rows[$groupKey] ?? 0) + \count($rows);
            }

            foreach ($rows as $row) {
                $this->countValue($field->key, \is_array($row) ? ($row[$field->field] ?? null) : null);
            }
        }
    }

    public function count(string $fieldKey, string $value): int
    {
        return $this->answers[$fieldKey][$value] ?? 0;
    }

    public function rows(string $groupKey): int
    {
        return $this->rows[$groupKey] ?? 0;
    }

    private function countValue(string $fieldKey, mixed $value): void
    {
        // Several options can be chosen in one field; each counts.
        foreach (\is_array($value) ? $value : [$value] as $single) {
            $normalized = self::normalize($single);
            if ($normalized !== null) {
                $this->answers[$fieldKey][$normalized] = ($this->answers[$fieldKey][$normalized] ?? 0) + 1;
            }
        }
    }

    private static function normalize(mixed $value): ?string
    {
        if (\is_bool($value)) {
            return $value ? '1' : '0';
        }

        return \is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
