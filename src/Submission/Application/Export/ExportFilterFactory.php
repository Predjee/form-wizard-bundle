<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Describes which filters an export of one form offers, and turns the admin's choice into a filter.
 * Answer filters may only use the fields (and operators) of that form, so nothing arbitrary reaches the data.
 *
 * @internal
 *
 * @phpstan-type FilterField array{key: string, step: string, field: string, group: ?string, groupLabel: ?string, stepTitle: string, label: string, type: string, operators: list<string>, values: string, options: list<array{value: string, label: string}>}
 */
final readonly class ExportFilterFactory
{
    private const string REPEATABLE_GROUP = 'repeatable_group';

    public function __construct(
        private ConditionFieldTypes $conditionFields,
        private TranslatorInterface $translator,
        private FormPaymentProfileInterface $payments,
        private SpreadsheetExportWriterInterface $spreadsheets,
    ) {
    }

    /**
     * @return array{formats: list<string>, hasPayment: bool, statuses: list<array{value: string, label: string}>, defaultStatuses: list<string>, fields: list<FilterField>}
     */
    public function options(FormInterface $form, string $locale): array
    {
        $hasPayment = $this->payments->collectsPayment($form);
        $statuses = array_filter(
            SubmissionStatus::cases(),
            fn (SubmissionStatus $status): bool => $this->payments->offersPayments() || $status !== SubmissionStatus::AwaitingPayment,
        );

        return [
            'formats' => $this->spreadsheets->isSupported() ? ['xlsx', 'csv'] : ['csv'],
            'hasPayment' => $hasPayment,
            'statuses' => array_map(fn (SubmissionStatus $status): array => [
                'value' => $status->value,
                'label' => $this->translator->trans('yiggle_hive.submission.status.' . $status->value, [], 'yiggle_hive', $locale),
            ], array_values($statuses)),
            'defaultStatuses' => $hasPayment
                ? [SubmissionStatus::Completed->value]
                : array_values(array_map(
                    static fn (SubmissionStatus $status): string => $status->value,
                    array_filter($statuses, static fn (SubmissionStatus $status): bool => $status !== SubmissionStatus::Cancelled),
                )),
            'fields' => array_values($this->questions($form, $locale)),
        ];
    }

    /**
     * @param array<string, mixed> $query
     *
     * @throws \InvalidArgumentException when a value is not valid for this form
     */
    public function fromQuery(FormInterface $form, array $query): SubmissionExportFilter
    {
        $from = $this->date($query['from'] ?? null);
        $to = $this->date($query['to'] ?? null);
        if ($from !== null && $to !== null && $to < $from) {
            throw new \InvalidArgumentException('The period ends before it starts.');
        }

        $statuses = [];
        foreach ((array) ($query['statuses'] ?? []) as $status) {
            if ($status === '') {
                continue;
            }
            $statuses[] = SubmissionStatus::tryFrom(\is_string($status) ? $status : '') ?? throw new \InvalidArgumentException('Unknown submission status.');
        }

        return new SubmissionExportFilter(
            from: $from,
            until: $to?->modify('+1 day'),
            statuses: $statuses,
            minTotalMinor: $this->minor($query['minTotal'] ?? null, $currency = Currency::of($this->payments->currency($form))),
            maxTotalMinor: $this->minor($query['maxTotal'] ?? null, $currency),
            fields: $this->fieldFilters($form, $query['filters'] ?? null),
        );
    }

    /**
     * The questions an answer filter may use, by key; options of a type that brings its own are labelled only when a
     * locale is given.
     *
     * @return array<string, FilterField>
     */
    public function questions(FormInterface $form, ?string $locale = null): array
    {
        $types = $this->conditionFields->all();
        $fields = [];

        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $label = $field->getLabel() ?: $field->getName();
                $config = $field->getConfig();

                if ($field->getType() !== self::REPEATABLE_GROUP) {
                    $this->addField($fields, $types, $locale, $step->getUuid(), $step->getTitle(), null, null, $field->getName(), $label, $field->getType(), $config);
                    continue;
                }

                foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $rowField) {
                    if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null) || ! \is_string($rowField['type'] ?? null)) {
                        continue;
                    }
                    $rowLabel = \is_string($rowField['label'] ?? null) && $rowField['label'] !== '' ? $rowField['label'] : $rowField['name'];
                    $this->addField($fields, $types, $locale, $step->getUuid(), $step->getTitle(), $field->getName(), $label, $rowField['name'], $label . ' › ' . $rowLabel, $rowField['type'], $rowField);
                }
            }
        }

        return $fields;
    }

    /**
     * @return list<ExportFieldFilter>
     */
    private function fieldFilters(FormInterface $form, mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === '[]') {
            return [];
        }

        $filters = \is_string($raw) ? json_decode($raw, true) : null;
        if (! \is_array($filters) || ! array_is_list($filters)) {
            throw new \InvalidArgumentException('Invalid answer filters.');
        }

        $fields = $this->questions($form);
        $result = [];
        foreach ($filters as $filter) {
            $field = \is_array($filter) && \is_string($filter['key'] ?? null) ? ($fields[$filter['key']] ?? null) : null;
            $operator = \is_array($filter) && \is_string($filter['operator'] ?? null) ? ConditionOperator::tryFrom($filter['operator']) : null;
            if ($field === null || $operator === null || ! \in_array($operator->value, $field['operators'], true)) {
                throw new \InvalidArgumentException('Unknown field or operator in the answer filters.');
            }

            $reference = $field['group'] === null
                ? new ConditionFieldReference($field['step'], $field['field'])
                : new ConditionFieldReference(ConditionFieldReference::CURRENT_ROW, $field['field']);

            $result[] = new ExportFieldFilter($field['step'], new ConditionRule($reference, $operator, $filter['value'] ?? null), $field['group']);
        }

        return $result;
    }

    /**
     * @param array<string, FilterField> $fields
     * @param array<string, array{operators: list<string>, values: string, choices?: list<string>}> $types
     * @param array<string, mixed> $config
     */
    private function addField(array &$fields, array $types, ?string $locale, string $step, string $stepTitle, ?string $group, ?string $groupLabel, string $name, string $label, string $type, array $config): void
    {
        $operators = $types[$type]['operators'] ?? [];
        if ($operators === []) {
            return;
        }

        $key = implode('::', array_filter([$step, $group, $name], static fn (?string $part): bool => $part !== null));
        $fields[$key] = [
            'key' => $key,
            'step' => $step,
            'field' => $name,
            'group' => $group,
            'groupLabel' => $groupLabel,
            'stepTitle' => $stepTitle,
            'label' => $label,
            'type' => $type,
            'operators' => $operators,
            'values' => $types[$type]['values'],
            'options' => $locale !== null && isset($types[$type]['choices']) ? $this->conditionFields->fixedOptions($type, $locale) : $this->choices($types[$type]['values'], $config),
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array{value: string, label: string}>
     */
    private function choices(string $kind, array $config): array
    {
        if ($kind === 'yes_no') {
            return [
                [
                    'value' => '1',
                    'label' => \is_string($config['yesLabel'] ?? null) && $config['yesLabel'] !== '' ? $config['yesLabel'] : '',
                ],
                [
                    'value' => '0',
                    'label' => \is_string($config['noLabel'] ?? null) && $config['noLabel'] !== '' ? $config['noLabel'] : '',
                ],
            ];
        }
        if ($kind !== 'options' || ! \is_array($config['options'] ?? null)) {
            return [];
        }

        $choices = [];
        foreach ($config['options'] as $option) {
            if (\is_array($option) && isset($option['value']) && \is_scalar($option['value']) && (string) $option['value'] !== '') {
                $label = \is_string($option['label'] ?? null) && $option['label'] !== '' ? $option['label'] : (string) $option['value'];
                $choices[] = [
                    'value' => (string) $option['value'],
                    'label' => $label,
                ];
            }
        }

        return $choices;
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        // createFromFormat() rolls 2027-02-30 over to March; only a date that reads back the same is one.
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Invalid date.');
        }

        return $date;
    }

    private function minor(mixed $value, Currency $currency): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $normalized = \is_string($value) ? str_replace(',', '.', $value) : $value;
        if (! is_numeric($normalized)) {
            throw new \InvalidArgumentException('Invalid amount.');
        }

        return $currency->toMinor(\is_string($normalized) ? $normalized : (string) $normalized);
    }
}
