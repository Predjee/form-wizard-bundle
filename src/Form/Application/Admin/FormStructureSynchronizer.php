<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindRegistry;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Synchronizes the form's steps and fields with the admin editor's structure. New steps and step fields
 * are persisted through the aggregate's cascades, removed steps through orphan removal. A step field keeps its
 * uuid when the editor moves it to another step, so removed step fields are deleted explicitly.
 *
 * @internal
 */
final readonly class FormStructureSynchronizer
{
    private const string FIELD_NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,63}$/D';

    private const array RESERVED_QUERY_PARAMS = ['return_to', 'fw_submission', 'fw_wizard_id', 'fw_sig', 'fw_expires', '_expiration', 'id'];

    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private StepFieldRemoverInterface $stepFields,
        private AdminConditionParser $conditions = new AdminConditionParser(),
        private FormKindRegistry $kinds = new FormKindRegistry(),
        private OptionSourceRegistry $optionSources = new OptionSourceRegistry(),
    ) {
    }

    /**
     * @param list<WizardStepInput> $stepInputs
     */
    public function sync(WizardFormInterface $form, array $stepInputs): void
    {
        $this->assertUniquePrefillParams($stepInputs);

        /** @var array<string, WizardStep> $existingByUuid */
        $existingByUuid = [];
        /** @var array<string, WizardStepField> $existingFields */
        $existingFields = [];
        foreach ($form->getSteps() as $existingStep) {
            $existingByUuid[$existingStep->getUuid()] = $existingStep;
            foreach ($existingStep->getStepFields() as $existingSf) {
                $existingFields[$existingSf->getUuid()] = $existingSf;
            }
        }
        /** @var array<string, true> $keptFields */
        $keptFields = [];

        /** @var array<string, true> $keep */
        $keep = [];

        foreach ($stepInputs as $index => $stepInput) {
            $stepUuid = $this->ensureUuid($stepInput->id);

            try {
                $step = $existingByUuid[$stepUuid] ?? $this->createStep($stepUuid);

                $step->setTitle($stepInput->title);
                $step->setPosition($index);
                $step->setStepInstruction($stepInput->stepInstruction);
                $step->setConditions($this->conditions->parse($stepInput->conditions, $stepInput->title));

                $this->syncFields($step, array_values($stepInput->fields), $existingFields, $keptFields);
            } catch (InvalidWizardDefinition $exception) {
                throw $exception->at($stepUuid);
            }

            if (! isset($existingByUuid[$stepUuid])) {
                $form->addStep($step);
            }

            $keep[$stepUuid] = true;
        }

        foreach ($existingFields as $uuid => $existingSf) {
            if (! isset($keptFields[$uuid])) {
                $existingSf->getStep()->removeStepField($existingSf);
                $this->stepFields->remove($existingSf);
            }
        }

        foreach ($form->getSteps() as $existingStep) {
            if (! isset($keep[$existingStep->getUuid()])) {
                $form->removeStep($existingStep);
            }
        }

        $this->assertKindRules($form);
    }

    /**
     * The form kind decides which field types a form may use and which steps it keeps (FW-992); the builder only
     * offers those, so this catches a request that bypasses it.
     */
    private function assertKindRules(WizardFormInterface $form): void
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
                        throw new InvalidWizardDefinition(\sprintf('The field "%s" cannot be used in this kind of form.', $field->getLabel() ?: $field->getName()), stepId: $step->getUuid(), fieldId: $stepField->getUuid());
                    }
                }
            }
        }

        foreach ($kind->requiredSteps() as $required) {
            if (! isset($present[$required->key])) {
                throw new InvalidWizardDefinition(\sprintf('The step "%s" is needed for this kind of form and cannot be removed.', $required->title));
            }
        }
    }

    /**
     * Step ids may come from the admin so conditions can reference steps that are not saved yet.
     */
    private function createStep(string $uuid): WizardStep
    {
        if ($this->forms->isStepIdInUse($uuid)) {
            throw new InvalidWizardDefinition(sprintf('Step id "%s" is already used by another wizard.', $uuid));
        }

        return new WizardStep($uuid);
    }

    private function ensureUuid(?string $id): string
    {
        return ($id !== null && $id !== '') ? $id : Uuid::v7()->toRfc4122();
    }

    /**
     * @param list<WizardStepFieldInput> $fieldInputs
     * @param array<string, WizardStepField> $existingFields the step fields of the whole form, by uuid
     * @param array<string, true> $keptFields the uuids used so far in this save
     */
    private function syncFields(WizardStep $step, array $fieldInputs, array $existingFields, array &$keptFields): void
    {
        $problem = $this->nameProblem(
            array_map(static fn (WizardStepFieldInput $input): string => $input->name, $fieldInputs),
            $step->getTitle(),
        );
        if ($problem !== null) {
            throw new InvalidWizardDefinition($problem[1], stepId: $step->getUuid(), fieldId: $fieldInputs[$problem[0]]->id);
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
                throw new InvalidWizardDefinition($problem[1], stepId: $step->getUuid(), fieldId: $fieldInput->id, row: $problem[0]);
            }
        }

        foreach ($fieldInputs as $index => $fieldInput) {
            $sfUuid = $this->ensureUuid($fieldInput->id);
            // A copied block carries the id of its original; the copy becomes a field of its own.
            if (isset($keptFields[$sfUuid])) {
                $sfUuid = $this->ensureUuid(null);
            }

            $sf = $existingFields[$sfUuid] ?? null;

            if ($sf === null) {
                $field = new WizardField();
                $sf = new WizardStepField($step, $field, $sfUuid);
                $step->addStepField($sf);
            } else {
                $sf->moveTo($step);
                $field = $sf->getField();
            }

            try {
                $this->applyField($field, $fieldInput);
                $sf->setConditions($this->conditions->parse($fieldInput->conditions, $fieldInput->label ?: $fieldInput->name));
            } catch (InvalidWizardDefinition $exception) {
                throw $exception->at($step->getUuid(), $fieldInput->id);
            }

            $sf->setPosition($index);
            $sf->setWidth($fieldInput->width);
            $sf->setRequired($fieldInput->required);
            $sf->setIncludeInAdminMail($fieldInput->includeInAdminMail ?? false);
            $sf->setIncludeInCustomerMail($fieldInput->includeInCustomerMail ?? false);

            $keptFields[$sfUuid] = true;
        }
    }

    /**
     * Field names become form names and keys of the stored answers: they must be usable and unique,
     * otherwise the public form breaks or one answer silently overwrites another.
     *
     * @param list<string> $names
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
     * @param list<WizardStepInput> $stepInputs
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
                if (preg_match(self::FIELD_NAME, $param) !== 1 || \in_array($param, self::RESERVED_QUERY_PARAMS, true)) {
                    throw new InvalidWizardDefinition(\sprintf('"%s" cannot be used as a name in the link. Use letters, digits, - and _ only, without spaces.', $param), stepId: $stepInput->id, fieldId: $fieldInput->id);
                }
                if (isset($seen[$param])) {
                    throw new InvalidWizardDefinition(\sprintf('The name in the link "%s" is used by more than one field. Every field needs its own name.', $param), stepId: $stepInput->id, fieldId: $fieldInput->id);
                }
                $seen[$param] = true;
            }
        }
    }

    private function applyField(WizardField $field, WizardStepFieldInput $input): void
    {
        $field->setName($input->name);
        $field->setLabel($input->label);
        $field->setType($input->type);
        $field->setConfig($this->conditions->configWithConditions($input->getExtraData(), $input->label ?: $input->name));

        $this->optionSources->applyTo($field);
    }
}
