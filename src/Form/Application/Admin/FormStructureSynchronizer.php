<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Synchronizes the form's steps and fields with the admin editor's structure. New steps and step fields
 * are persisted through the aggregate's cascades, removed steps through orphan removal. A step field keeps its
 * uuid when the editor moves it to another step, so removed step fields are deleted explicitly.
 *
 * @internal
 */
final readonly class FormStructureSynchronizer
{
    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private StepFieldRemoverInterface $stepFields,
        private AdminConditionParser $conditions = new AdminConditionParser(),
        private FormStructureRules $rules = new FormStructureRules(),
        private OptionSourceRegistry $optionSources = new OptionSourceRegistry(),
    ) {
    }

    /**
     * @param list<WizardStepInput> $stepInputs
     */
    public function sync(WizardFormInterface $form, array $stepInputs): void
    {
        $this->rules->assertInput($stepInputs);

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
            $keep[$this->syncStep($form, $stepInput, $index, $existingByUuid, $existingFields, $keptFields)] = true;
        }

        $this->removeDropped($form, $existingFields, $keep, $keptFields);

        $this->rules->assertKindRules($form);
    }

    /**
     * @param array<string, WizardStep> $existingByUuid
     * @param array<string, WizardStepField> $existingFields
     * @param array<string, true> $keptFields
     *
     * @return string the step's uuid
     */
    private function syncStep(WizardFormInterface $form, WizardStepInput $stepInput, int $index, array $existingByUuid, array $existingFields, array &$keptFields): string
    {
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

        return $stepUuid;
    }

    /**
     * Removed steps go through orphan removal; removed step fields are deleted explicitly, as a field that moved to
     * another step must survive.
     *
     * @param array<string, WizardStepField> $existingFields
     * @param array<string, true> $keptSteps
     * @param array<string, true> $keptFields
     */
    private function removeDropped(WizardFormInterface $form, array $existingFields, array $keptSteps, array $keptFields): void
    {
        foreach ($existingFields as $uuid => $existingSf) {
            if (! isset($keptFields[$uuid])) {
                $existingSf->getStep()->removeStepField($existingSf);
                $this->stepFields->remove($existingSf);
            }
        }

        foreach ($form->getSteps() as $existingStep) {
            if (! isset($keptSteps[$existingStep->getUuid()])) {
                $form->removeStep($existingStep);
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

    private function applyField(WizardField $field, WizardStepFieldInput $input): void
    {
        $field->setName($input->name);
        $field->setLabel($input->label);
        $field->setType($input->type);
        $field->setConfig($this->conditions->configWithConditions($input->getExtraData(), $input->label ?: $input->name));

        $this->optionSources->applyTo($field);
    }
}
