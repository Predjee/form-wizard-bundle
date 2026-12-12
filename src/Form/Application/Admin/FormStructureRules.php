<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\OptionSourceFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;

/**
 * What the builder's structure must satisfy before it is saved: usable and unique field names, link parameters
 * that fill one field each, and the field types and steps the form kind allows. The builder only offers valid
 * choices, so these catch a request that bypasses it.
 *
 * @internal
 */
final readonly class FormStructureRules
{
    private const string FIELD_NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,63}$/D';

    public function __construct(
        private FieldTypeRegistryInterface $fieldTypes,
        private FormKindRegistry $kinds = new FormKindRegistry(),
    ) {
    }

    /**
     * @param list<StepInput> $stepInputs
     */
    public function assertInput(array $stepInputs): void
    {
        $this->assertUniquePrefillParams($stepInputs);
        foreach ($stepInputs as $stepInput) {
            $this->assertFieldNames($stepInput);
        }
    }

    /**
     * The form kind decides which field types a form may use and which steps it keeps.
     */
    public function assertKindRules(FormInterface $form): void
    {
        $kind = $this->kinds->of($form);
        if ($kind === null) {
            return;
        }

        $present = [];
        foreach ($form->getSteps() as $step) {
            if ($step->getKindStep() !== null) {
                $present[$step->getKindStep()] = true;
            }
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $rows = $field->getConfig()['rowFields'] ?? [];
                $rowTypes = \is_array($rows) ? array_map(static fn (mixed $row): string => \is_array($row) && \is_string($row['type'] ?? null) ? $row['type'] : '', $rows) : [];
                foreach ([$field->getType(), ...array_filter($rowTypes)] as $type) {
                    if (! $this->kinds->allowsFieldType($form, $type)) {
                        throw new InvalidFormDefinition(\sprintf('The field "%s" cannot be used in this kind of form.', $field->getLabel() ?: $field->getName()), stepId: $step->getUuid(), fieldId: $stepField->getUuid());
                    }
                }
            }
        }

        foreach ($kind->requiredSteps() as $required) {
            if (! isset($present[$required->key])) {
                throw new InvalidFormDefinition(\sprintf('The step "%s" is needed for this kind of form and cannot be removed.', $required->title));
            }
        }
    }

    /**
     * A role or an option source is only stored on a field whose type offers it, so readers can trust the config.
     */
    public function assertFieldCapabilities(FormInterface $form): void
    {
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if (! $this->fieldTypes->has($field->getType())) {
                    continue;
                }
                $type = $this->fieldTypes->get($field->getType());
                $config = $field->getConfig();
                $role = FieldRole::fromConfig($config['role'] ?? null);
                $label = $field->getLabel() ?: $field->getName();
                if ($role !== null && ! \in_array($role, $type->getFieldRoles(), true)) {
                    throw new InvalidFormDefinition(\sprintf('The field "%s" cannot be used for these details.', $label), stepId: $step->getUuid(), fieldId: $stepField->getUuid());
                }
                if (\is_string($config['optionSource'] ?? null) && $config['optionSource'] !== '' && ! $type instanceof OptionSourceFieldTypeInterface) {
                    throw new InvalidFormDefinition(\sprintf('The field "%s" cannot take its options from a list.', $label), stepId: $step->getUuid(), fieldId: $stepField->getUuid());
                }
            }
        }
    }

    /**
     * Field names become form names and keys of the stored answers: they must be usable and unique, otherwise the
     * public form breaks or one answer silently overwrites another. The same holds for the fields of a repeated row.
     */
    private function assertFieldNames(StepInput $stepInput): void
    {
        $fieldInputs = array_values($stepInput->fields);
        $problem = $this->nameProblem(array_map(static fn (StepFieldInput $input): string => $input->name, $fieldInputs), $stepInput->title);
        if ($problem !== null) {
            throw new InvalidFormDefinition($problem[1], stepId: $stepInput->id, fieldId: $fieldInputs[$problem[0]]->id);
        }

        foreach ($fieldInputs as $fieldInput) {
            $rows = $fieldInput->getExtraData()['rowFields'] ?? null;
            if (! \is_array($rows)) {
                continue;
            }
            $problem = $this->nameProblem(
                array_map(static fn (mixed $row): string => \is_array($row) && \is_scalar($row['name'] ?? null) ? (string) $row['name'] : '', array_values($rows)),
                $fieldInput->label ?: $fieldInput->name,
            );
            if ($problem !== null) {
                throw new InvalidFormDefinition($problem[1], stepId: $stepInput->id, fieldId: $fieldInput->id, row: $problem[0]);
            }
        }
    }

    /**
     * @param list<string> $names
     *
     * @return array{int, string}|null the position of the first unusable name and why
     */
    private function nameProblem(array $names, string $owner): ?array
    {
        $seen = [];
        foreach ($names as $index => $name) {
            if (preg_match(self::FIELD_NAME, $name) !== 1) {
                return [$index, \sprintf('"%s" in "%s" is not a valid name (key). Use letters, digits, - and _ only, without spaces.', $name, $owner)];
            }
            if (isset($seen[$name])) {
                return [$index, \sprintf('The name (key) "%s" is used more than once in "%s". Every field needs its own name.', $name, $owner)];
            }
            $seen[$name] = true;
        }

        return null;
    }

    /**
     * A link parameter fills exactly one field, and must survive in a URL without encoding.
     *
     * @param list<StepInput> $stepInputs
     */
    private function assertUniquePrefillParams(array $stepInputs): void
    {
        $seen = [];
        foreach ($stepInputs as $stepInput) {
            foreach ($stepInput->fields as $fieldInput) {
                $param = $fieldInput->getExtraData()['prefillParam'] ?? null;
                if (! \is_string($param) || trim($param) === '') {
                    continue;
                }
                $param = trim($param);
                if (preg_match(self::FIELD_NAME, $param) !== 1 || \in_array($param, SubmissionFlowQuery::RESERVED, true)) {
                    throw new InvalidFormDefinition(\sprintf('"%s" cannot be used as a name in the link. Use letters, digits, - and _ only, without spaces.', $param), stepId: $stepInput->id, fieldId: $fieldInput->id);
                }
                if (isset($seen[$param])) {
                    throw new InvalidFormDefinition(\sprintf('The name in the link "%s" is used by more than one field. Every field needs its own name.', $param), stepId: $stepInput->id, fieldId: $fieldInput->id);
                }
                $seen[$param] = true;
            }
        }
    }
}
