<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The first answered field with a role counts.
 *
 * @internal
 */
final readonly class RoleAnswers
{
    /**
     * @param array<string, mixed> $answers answer per role value
     */
    private function __construct(
        private array $answers,
    ) {
    }

    /**
     * @param array<string, mixed> $visibleData answers keyed by step uuid, hidden fields already removed
     */
    public static function of(FormInterface $form, array $visibleData): self
    {
        $answers = [];
        foreach ($form->getSteps() as $step) {
            $stepData = $visibleData[$step->getUuid()] ?? null;
            if (! \is_array($stepData)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $role = FieldRole::fromConfig($field->getConfig()['role'] ?? null);
                if ($role !== null && \array_key_exists($field->getName(), $stepData)) {
                    $answers[$role->value] ??= $stepData[$field->getName()];
                }
            }
        }

        return new self($answers);
    }

    public function answer(FieldRole $role): mixed
    {
        return $this->answers[$role->value] ?? null;
    }

    /**
     * Null when it is not text or blank.
     */
    public function text(FieldRole $role, int $limit): ?string
    {
        $answer = $this->answer($role);
        if (! \is_string($answer) || trim($answer) === '') {
            return null;
        }

        return mb_substr(trim($answer), 0, $limit);
    }
}
