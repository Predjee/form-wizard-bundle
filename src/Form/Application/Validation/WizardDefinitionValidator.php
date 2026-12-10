<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Validation;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\FixedOptionsFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;

/**
 * Finds configuration problems the public form silently tolerates: empty steps, fields without a label, rules
 * pointing to fields or options that no longer exist, required fields that can never be shown, mails without
 * receivers and prices that cannot be charged. The visual builder runs the same checks (`definitionProblems.js`).
 *
 * @internal
 */
final readonly class WizardDefinitionValidator
{
    public function __construct(
        private WizardFieldTypeRegistryInterface $fieldTypes,
        /**
         * @var iterable<WizardDefinitionCheckInterface>
         */
        #[AutowireIterator(WizardDefinitionCheckInterface::TAG)]
        private iterable $checks = [],
        private OptionSourceRegistry $optionSources = new OptionSourceRegistry(),
    ) {
    }

    /**
     * @return list<string>
     */
    public function validate(WizardFormInterface $form): array
    {
        $fields = $this->fieldIndex($form);
        [$problems, $hasPrices] = $this->scanSteps($form, $fields);

        foreach ($form->getMailSettings()->getReceivers() as $index => $receiver) {
            $receiverLabel = \sprintf('receiver %d (%s)', $index + 1, $receiver['email']);
            if (filter_var($receiver['email'], \FILTER_VALIDATE_EMAIL) === false) {
                $problems[] = \sprintf('%s is not a valid e-mail address.', ucfirst($receiverLabel));
            }
            $problems = [...$problems, ...$this->conditionProblems($this->conditions($receiver['conditions'] ?? null), $fields, $receiverLabel)];
        }

        foreach ($form->getMailSettings()->getCustomerTextBlocks() as $index => $block) {
            $problems = [...$problems, ...$this->conditionProblems($this->conditions($block['conditions'] ?? null), $fields, \sprintf('extra customer text %d', $index + 1))];
        }

        if (! $form->getMailSettings()->isDisableAdminMails() && $form->getMailSettings()->getReceivers() === []) {
            $problems[] = 'The mail to us is enabled, but there are no receivers.';
        }

        if (! $form->getMailSettings()->isDisableCustomerMails() && ($form->getMailSettings()->getCustomerEmailToField() ?? '') === '') {
            $problems[] = 'The mail to the customer is enabled, but no e-mail field is chosen to send it to.';
        }

        foreach ($this->checks as $check) {
            $problems = [...$problems, ...$check->problems($form, $hasPrices)];
        }

        return $problems;
    }

    /**
     * Problems in the steps and fields only, without mails and other contexts' checks (the form overview names
     * those on their own).
     *
     * @return list<string>
     */
    public function stepProblems(WizardFormInterface $form): array
    {
        return $this->scanSteps($form, $this->fieldIndex($form))[0];
    }

    /**
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     *
     * @return array{0: list<string>, 1: bool} the problems and whether the form has prices
     */
    private function scanSteps(WizardFormInterface $form, array $fields): array
    {
        $problems = [];
        $roles = [];

        foreach ($form->getOrderedSteps() as $step) {
            $stepLabel = \sprintf('step "%s"', $step->getTitle());
            $problems = [...$problems, ...$this->conditionProblems($step->getConditions(), $fields, $stepLabel)];
            if ($step->getStepFields() === []) {
                $problems[] = \sprintf('%s has no fields.', ucfirst($stepLabel));
            }
            foreach ($step->getStepFields() as $stepField) {
                $problems = [...$problems, ...$this->fieldProblems($stepField, $stepLabel, $fields, $roles)];
            }
        }

        return [$problems, new FormPrices($this->fieldTypes)->onFields($form)];
    }

    /**
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     * @param array<string, string> $roles labels of the fields that already hold a role, by role
     *
     * @return list<string>
     */
    private function fieldProblems(WizardStepField $stepField, string $stepLabel, array $fields, array &$roles): array
    {
        $field = $stepField->getField();
        $label = \sprintf('field "%s" in %s', $field->getLabel() ?: $field->getName(), $stepLabel);
        if (! $this->fieldTypes->has($field->getType())) {
            return [\sprintf('%s has the unknown type "%s".', ucfirst($label), $field->getType())];
        }

        $config = $field->getConfig();
        $problems = trim($field->getLabel() ?? '') === '' ? [\sprintf('%s has no label.', ucfirst($label))] : [];
        $problems = [...$problems, ...$this->roleProblems($config['role'] ?? null, $field->getType(), $label, $roles)];
        $source = $field->getOptionSource();
        if ($source !== null && ! $this->optionSources->has($source)) {
            $problems[] = \sprintf('%s takes its options from a list that no longer exists, so it offers no options.', ucfirst($label));
        }
        $problems = [...$problems, ...$this->visibilityProblems($stepField->getConditions(), $stepField->isRequired(), $fields, $label)];

        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
            if (\is_array($option)) {
                $optionLabel = \sprintf('option "%s" of %s', \is_scalar($option['label'] ?? null) ? $option['label'] : '?', $label);
                $problems = [...$problems, ...$this->conditionProblems($this->conditions($option['conditions'] ?? null), $fields, $optionLabel)];
                $problems = [...$problems, ...PriceValueProblems::of($option['price'] ?? null, $optionLabel)];
            }
        }

        return [
            ...$problems,
            ...$this->rowProblems($field->getType(), $config, $fields, $label),
            ...PriceValueProblems::of($config['price'] ?? null, $label),
            ...PriceValueProblems::of($stepField->getBasePrice(), $label),
        ];
    }

    /**
     * The fields inside a repeatable group.
     *
     * @param array<string, mixed> $config
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     *
     * @return list<string>
     */
    private function rowProblems(string $type, array $config, array $fields, string $label): array
    {
        $rowNames = [];
        foreach (\is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [] as $row) {
            if (\is_array($row) && \is_string($row['name'] ?? null)) {
                $rowNames[$row['name']] = $row;
            }
        }
        $problems = $type === CoreFieldType::REPEATABLE_GROUP && $rowNames === [] ? [\sprintf('%s has no fields to repeat.', ucfirst($label))] : [];

        foreach ($rowNames as $rowName => $row) {
            $rowLabel = \sprintf('row field "%s" of %s', $rowName, $label);
            if (($row['role'] ?? '') !== '') {
                $problems[] = \sprintf('%s is used for business or tax details, which a field inside a group cannot be.', ucfirst($rowLabel));
            }
            if (! \is_string($row['label'] ?? null) || trim($row['label']) === '') {
                $problems[] = \sprintf('%s has no label.', ucfirst($rowLabel));
            }
            $problems = [
                ...$problems,
                ...$this->visibilityProblems($this->conditions($row['conditions'] ?? null), ($row['required'] ?? false) === true, $fields, $rowLabel, array_keys($rowNames)),
                ...PriceValueProblems::of($row['price'] ?? null, $rowLabel),
            ];
        }

        return $problems;
    }

    /**
     * Rules that point nowhere, or a required field whose rules can never all hold.
     *
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     * @param list<string> $rowFields
     *
     * @return list<string>
     */
    private function visibilityProblems(?ConditionSet $conditions, bool $required, array $fields, string $label, array $rowFields = []): array
    {
        $problems = $this->conditionProblems($conditions, $fields, $label, $rowFields);
        if ($problems === [] && $required && ContradictoryConditions::contradict($conditions)) {
            $problems[] = \sprintf('%s is required, but its visibility rules contradict each other, so it is never shown.', ucfirst($label));
        }

        return $problems;
    }

    /**
     * @param array<string, array<string, array{options: list<string>|null}>> $fields
     * @param list<string> $rowFields
     * @return list<string>
     */
    private function conditionProblems(?ConditionSet $conditions, array $fields, string $owner, array $rowFields = []): array
    {
        $problems = [];
        foreach ($conditions->rules ?? [] as $rule) {
            $reference = $rule->field;
            if ($reference->stepUuid === ConditionFieldReference::CURRENT_ROW) {
                if (! \in_array($reference->fieldName, $rowFields, true)) {
                    $problems[] = \sprintf('A rule of %s refers to the row field "%s", which no longer exists.', $owner, $reference->fieldName);
                }
                continue;
            }

            $source = $fields[$reference->stepUuid][$reference->fieldName] ?? null;
            if ($source === null) {
                $problems[] = \sprintf('A rule of %s refers to the field "%s", which no longer exists.', $owner, $reference->fieldName);
                continue;
            }

            $options = $source['options'];
            if ($options === null || ! \in_array($rule->operator, [ConditionOperator::Is, ConditionOperator::IsNot, ConditionOperator::IsOneOf, ConditionOperator::IsNoneOf], true)) {
                continue;
            }
            foreach (\is_array($rule->value) ? $rule->value : [$rule->value] as $value) {
                if (\is_scalar($value) && ! \in_array((string) $value, $options, true)) {
                    $problems[] = \sprintf('A rule of %s refers to the option "%s" of "%s", which no longer exists.', $owner, (string) $value, $reference->fieldName);
                }
            }
        }

        return $problems;
    }

    /**
     * @param array<string, string> $roles labels of the fields that already hold a role, by role
     * @return list<string>
     */
    private function roleProblems(mixed $value, string $type, string $label, array &$roles): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $role = FieldRole::fromConfig($value);
        if ($role === null || ! $role->fitsType($type)) {
            return [\sprintf('%s is used for details this kind of field cannot hold.', ucfirst($label))];
        }
        if (isset($roles[$role->value])) {
            return [\sprintf('%s and %s are both used for the same details; only one field can be.', ucfirst($roles[$role->value]), $label)];
        }
        $roles[$role->value] = $label;

        return [];
    }

    /**
     * Option values per field, or null for fields without a fixed list of options.
     *
     * @return array<string, array<string, array{options: list<string>|null}>>
     */
    private function fieldIndex(WizardFormInterface $form): array
    {
        $index = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $config = $stepField->getField()->getConfig();
                $options = null;
                $handler = $this->fieldTypes->has($stepField->getField()->getType()) ? $this->fieldTypes->get($stepField->getField()->getType()) : null;
                if ($handler instanceof FixedOptionsFieldTypeInterface) {
                    $options = $handler->getFixedOptionValues();
                }
                if (\is_array($config['options'] ?? null)) {
                    $options = [];
                    foreach ($config['options'] as $option) {
                        if (\is_array($option) && \is_scalar($option['value'] ?? null)) {
                            $options[] = (string) $option['value'];
                        }
                    }
                }
                $index[$step->getUuid()][$stepField->getField()->getName()] = [
                    'options' => $options,
                ];
            }
        }

        return $index;
    }

    private function conditions(mixed $data): ?ConditionSet
    {
        if (! \is_array($data) || ($data['rules'] ?? []) === []) {
            return null;
        }

        try {
            /** @var array<string, mixed> $data */
            return ConditionSet::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
