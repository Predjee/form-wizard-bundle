<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Condition;

/**
 * @api
 */
final readonly class ConditionSet
{
    /**
     * @param list<ConditionRule> $rules
     */
    public function __construct(
        public string $match = 'all',
        public array $rules = []
    ) {
        if (! \in_array($match, ['all', 'any'], true) || ! array_is_list($rules) || ! array_all($rules, self::isRule(...))) {
            throw new \InvalidArgumentException('Conditions require all or any and a flat list of rules.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (! \is_string($data['match'] ?? null) || ! \is_array($data['rules'] ?? null) || ! array_is_list($data['rules'])) {
            throw new \InvalidArgumentException('Invalid condition set.');
        }
        $rules = [];
        foreach ($data['rules'] as $rule) {
            if (! \is_array($rule)) {
                throw new \InvalidArgumentException('Invalid condition rule.');
            }
            $rules[] = ConditionRule::fromArray($rule);
        }

        return new self($data['match'], $rules);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'match' => $this->match,
            'rules' => array_map(static fn (ConditionRule $rule): array => $rule->toArray(), $this->rules),
        ];
    }

    private static function isRule(mixed $rule): bool
    {
        return $rule instanceof ConditionRule;
    }
}
