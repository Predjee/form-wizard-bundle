<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Synchronizes the form's steps and fields with the admin editor's structure. New steps and step fields
 * are persisted through the aggregate's cascades and removed ones through orphan removal.
 *
 * @internal
 */
final readonly class FormStructureSynchronizer
{
    private const string FIELD_NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,63}$/D';

    private const array RESERVED_QUERY_PARAMS = ['return_to', 'fw_submission', 'fw_wizard_id', 'fw_sig', 'fw_expires', '_expiration', 'id'];

    public function __construct(
        private WizardFormRepositoryInterface $forms,
        private AdminConditionParser $conditions = new AdminConditionParser(),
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
        foreach ($form->getSteps() as $existingStep) {
            $existingByUuid[$existingStep->getUuid()] = $existingStep;
        }

        /** @var array<string, true> $keep */
        $keep = [];

        foreach ($stepInputs as $index => $stepInput) {
            $stepUuid = $this->ensureUuid($stepInput->id);

            $step = $existingByUuid[$stepUuid] ?? $this->createStep($stepUuid);

            $step->setTitle($stepInput->title);
            $step->setPosition($index);
            $step->setStepInstruction($stepInput->stepInstruction);
            $step->setConditions($this->conditions->parse($stepInput->conditions, $stepInput->title));

            $this->syncFields($step, array_values($stepInput->fields));

            if (! isset($existingByUuid[$stepUuid])) {
                $form->addStep($step);
            }

            $keep[$stepUuid] = true;
        }

        foreach ($form->getSteps() as $existingStep) {
            if (! isset($keep[$existingStep->getUuid()])) {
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
     */
    private function syncFields(WizardStep $step, array $fieldInputs): void
    {
        $this->assertUniqueNames(
            array_map(static fn (WizardStepFieldInput $input): string => $input->name, $fieldInputs),
            $step->getTitle(),
        );
        foreach ($fieldInputs as $fieldInput) {
            $rows = $fieldInput->getExtraData()['rowFields'] ?? null;
            if (\is_array($rows)) {
                $this->assertUniqueNames(
                    array_map(static fn (mixed $row): string => \is_array($row) && \is_scalar($row['name'] ?? null) ? (string) $row['name'] : '', array_values($rows)),
                    $fieldInput->label ?: $fieldInput->name,
                );
            }
        }

        /** @var array<string, WizardStepField> $existingByUuid */
        $existingByUuid = [];
        foreach ($step->getStepFields() as $existingSf) {
            $existingByUuid[$existingSf->getUuid()] = $existingSf;
        }

        /** @var array<string, true> $keep */
        $keep = [];

        foreach ($fieldInputs as $index => $fieldInput) {
            $sfUuid = $this->ensureUuid($fieldInput->id);

            $sf = $existingByUuid[$sfUuid] ?? null;

            if ($sf === null) {
                $field = new WizardField();
                $sf = new WizardStepField($step, $field, $sfUuid);
                $step->addStepField($sf);
            } else {
                $field = $sf->getField();
            }

            $this->applyField($field, $fieldInput);

            $sf->setPosition($index);
            $sf->setWidth($fieldInput->width);
            $sf->setRequired($fieldInput->required);
            $sf->setIncludeInAdminMail($fieldInput->includeInAdminMail ?? false);
            $sf->setIncludeInCustomerMail($fieldInput->includeInCustomerMail ?? false);
            $sf->setConditions($this->conditions->parse($fieldInput->conditions, $fieldInput->label ?: $fieldInput->name));

            $keep[$sfUuid] = true;
        }

        foreach ($step->getStepFields() as $existingSf) {
            if (! isset($keep[$existingSf->getUuid()])) {
                $step->removeStepField($existingSf);
            }
        }
    }

    /**
     * Field names become form names and keys of the stored answers: they must be usable and unique,
     * otherwise the public form breaks or one answer silently overwrites another.
     *
     * @param list<string> $names
     */
    private function assertUniqueNames(array $names, string $owner): void
    {
        $seen = [];
        foreach ($names as $name) {
            if (preg_match(self::FIELD_NAME, $name) !== 1) {
                throw new InvalidWizardDefinition(\sprintf('"%s" in "%s" is not a valid name (key). Use letters, digits, - and _ only, without spaces.', $name, $owner));
            }
            if (isset($seen[$name])) {
                throw new InvalidWizardDefinition(\sprintf('The name (key) "%s" is used more than once in "%s". Every field needs its own name.', $name, $owner));
            }
            $seen[$name] = true;
        }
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
                    throw new InvalidWizardDefinition(\sprintf('"%s" cannot be used as a name in the link. Use letters, digits, - and _ only, without spaces.', $param));
                }
                if (isset($seen[$param])) {
                    throw new InvalidWizardDefinition(\sprintf('The name in the link "%s" is used by more than one field. Every field needs its own name.', $param));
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
    }
}
