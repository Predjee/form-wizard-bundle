<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Export\ExportFieldFilter;
use Yiggle\FormWizardBundle\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Application\Report\ReportField;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Export\XlsxWriter;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata\ConditionFieldMetadataFactory;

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
    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    public function __construct(
        private ConditionFieldMetadataFactory $conditionFields,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{formats: list<string>, hasPayment: bool, statuses: list<array{value: string, label: string}>, defaultStatuses: list<string>, fields: list<FilterField>}
     */
    public function options(WizardFormInterface $form, string $locale): array
    {
        $hasPayment = $form->getPaymentMode() !== PaymentMode::None;

        return [
            'formats' => XlsxWriter::isSupported() ? ['xlsx', 'csv'] : ['csv'],
            'hasPayment' => $hasPayment,
            'statuses' => array_map(fn (PaymentStatus $status): array => [
                'value' => $status->value,
                'label' => $this->translator->trans('yiggle_form_wizard.email.status.' . $status->value, [], 'yiggle_form_wizard', $locale),
            ], PaymentStatus::cases()),
            'defaultStatuses' => $hasPayment ? [PaymentStatus::Completed->value] : [],
            'fields' => array_values($this->fields($form)),
        ];
    }

    /**
     * Fields with fixed choices (options or yes/no), whose answers a report can count.
     *
     * @return list<ReportField>
     */
    public function choiceFields(WizardFormInterface $form): array
    {
        $result = [];
        foreach ($this->fields($form) as $field) {
            if ($field['options'] !== [] && \in_array($field['values'], ['options', 'yes_no'], true)) {
                $result[] = new ReportField($field['key'], $field['step'], $field['field'], $field['group'], $field['label'], $field['groupLabel'] ?? '', $field['options']);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @throws \InvalidArgumentException when a value is not valid for this form
     */
    public function fromQuery(WizardFormInterface $form, array $query): SubmissionExportFilter
    {
        $from = $this->date($query['from'] ?? null);
        $to = $this->date($query['to'] ?? null);

        $statuses = [];
        foreach ((array) ($query['statuses'] ?? []) as $status) {
            if ($status === '') {
                continue;
            }
            $statuses[] = PaymentStatus::tryFrom(\is_string($status) ? $status : '') ?? throw new \InvalidArgumentException('Unknown payment status.');
        }

        return new SubmissionExportFilter(
            from: $from,
            until: $to?->modify('+1 day'),
            statuses: $statuses,
            minTotalCents: $this->cents($query['minTotal'] ?? null),
            maxTotalCents: $this->cents($query['maxTotal'] ?? null),
            fields: $this->fieldFilters($form, $query['filters'] ?? null),
        );
    }

    /**
     * @return list<ExportFieldFilter>
     */
    private function fieldFilters(WizardFormInterface $form, mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === '[]') {
            return [];
        }

        $filters = \is_string($raw) ? json_decode($raw, true) : null;
        if (! \is_array($filters) || ! array_is_list($filters)) {
            throw new \InvalidArgumentException('Invalid answer filters.');
        }

        $fields = $this->fields($form);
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
     * @return array<string, FilterField>
     */
    private function fields(WizardFormInterface $form): array
    {
        $types = $this->conditionFields->fieldTypes();
        $fields = [];

        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $label = $field->getLabel() ?: $field->getName();
                $config = $field->getConfig();

                if ($field->getType() !== self::REPEATABLE_GROUP) {
                    $this->addField($fields, $types, $step->getUuid(), $step->getTitle(), null, null, $field->getName(), $label, $field->getType(), $config);
                    continue;
                }

                foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $rowField) {
                    if (! \is_array($rowField) || ! \is_string($rowField['name'] ?? null) || ! \is_string($rowField['type'] ?? null)) {
                        continue;
                    }
                    $rowLabel = \is_string($rowField['label'] ?? null) && $rowField['label'] !== '' ? $rowField['label'] : $rowField['name'];
                    /** @var array<string, mixed> $rowField */
                    $this->addField($fields, $types, $step->getUuid(), $step->getTitle(), $field->getName(), $label, $rowField['name'], $label . ' › ' . $rowLabel, $rowField['type'], $rowField);
                }
            }
        }

        return $fields;
    }

    /**
     * @param array<string, FilterField> $fields
     * @param array<string, array{operators: list<string>, values: string}> $types
     * @param array<string, mixed> $config
     */
    private function addField(array &$fields, array $types, string $step, string $stepTitle, ?string $group, ?string $groupLabel, string $name, string $label, string $type, array $config): void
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
            'options' => $this->choices($types[$type]['values'], $config),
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
                ['value' => '1', 'label' => \is_string($config['yesLabel'] ?? null) && $config['yesLabel'] !== '' ? $config['yesLabel'] : ''],
                ['value' => '0', 'label' => \is_string($config['noLabel'] ?? null) && $config['noLabel'] !== '' ? $config['noLabel'] : ''],
            ];
        }
        if ($kind !== 'options' || ! \is_array($config['options'] ?? null)) {
            return [];
        }

        $choices = [];
        foreach ($config['options'] as $option) {
            if (\is_array($option) && isset($option['value']) && \is_scalar($option['value']) && (string) $option['value'] !== '') {
                $label = \is_string($option['label'] ?? null) && $option['label'] !== '' ? $option['label'] : (string) $option['value'];
                $choices[] = ['value' => (string) $option['value'], 'label' => $label];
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
        if ($date === false) {
            throw new \InvalidArgumentException('Invalid date.');
        }

        return $date;
    }

    private function cents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $normalized = \is_string($value) ? str_replace(',', '.', $value) : $value;
        if (! is_numeric($normalized)) {
            throw new \InvalidArgumentException('Invalid amount.');
        }

        return (int) round((float) $normalized * 100);
    }
}
