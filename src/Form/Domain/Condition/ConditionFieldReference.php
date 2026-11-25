<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Condition;

/**
 * @api
 */
final readonly class ConditionFieldReference
{
    /**
     * Step key for fields in the same repeatable group row as the field that owns the rule.
     */
    public const string CURRENT_ROW = '@row';

    public function __construct(
        public string $stepUuid,
        public string $fieldName
    ) {
        if (trim($stepUuid) === '' || trim($fieldName) === '') {
            throw new \InvalidArgumentException('A condition source requires a step UUID and field name.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (! \is_string($data['step'] ?? null) || ! \is_string($data['name'] ?? null)) {
            throw new \InvalidArgumentException('Invalid condition field reference.');
        }

        return new self($data['step'], $data['name']);
    }

    /**
     * @return array{step: string, name: string}
     */
    public function toArray(): array
    {
        return [
            'step' => $this->stepUuid,
            'name' => $this->fieldName,
        ];
    }
}
