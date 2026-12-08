<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * The person's name in the submissions list, from the answers to the fields used for the first and last name.
 *
 * @internal
 */
final readonly class PersonNameSubmissionListColumn implements SubmissionListColumnInterface
{
    private const array NAME_ROLES = [FieldRole::FirstName, FieldRole::LastName];

    #[\Override]
    public function columns(array $submissions, string $locale): array
    {
        $fieldsByForm = [];
        $columns = [];
        foreach ($submissions as $submission) {
            $form = $submission->getForm();
            $fields = $fieldsByForm[$form->getUuid()] ??= self::nameFields($form);
            $name = self::name($fields, $submission->getData());
            if ($name !== null) {
                $columns[$submission->getUuid()] = [
                    'name' => $name,
                ];
            }
        }

        return $columns;
    }

    /**
     * @return list<array{step: string, field: string}> first name before last name
     */
    private static function nameFields(WizardFormInterface $form): array
    {
        $byRole = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $role = FieldRole::fromConfig($field->getConfig()['role'] ?? null);
                if ($role !== null && \in_array($role, self::NAME_ROLES, true) && $role->fitsType($field->getType())) {
                    $byRole[$role->value] ??= [
                        'step' => $step->getUuid(),
                        'field' => $field->getName(),
                    ];
                }
            }
        }

        return array_values(array_filter(array_map(
            static fn (FieldRole $role): ?array => $byRole[$role->value] ?? null,
            self::NAME_ROLES,
        )));
    }

    /**
     * @param list<array{step: string, field: string}> $fields
     * @param array<string, mixed> $data
     */
    private static function name(array $fields, array $data): ?string
    {
        $parts = [];
        foreach ($fields as $field) {
            $answer = \is_array($data[$field['step']] ?? null) ? ($data[$field['step']][$field['field']] ?? null) : null;
            if (\is_string($answer) && trim($answer) !== '') {
                $parts[] = trim($answer);
            }
        }

        return $parts === [] ? null : implode(' ', $parts);
    }
}
