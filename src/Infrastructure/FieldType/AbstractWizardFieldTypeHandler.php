<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;

/**
 * @internal Base implementation for wizard field type handlers.
 */
abstract class AbstractWizardFieldTypeHandler implements WizardFieldTypeHandlerInterface
{
    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::Is, ConditionOperator::IsNot, ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = [];

        if (($config['required'] ?? false) === true && $this->shouldUseNotBlankForRequired()) {
            $constraints[] = new Assert\NotBlank();
        }

        // Free text is stored in the session and the submission: never accept unbounded input.
        if ($this->maxLength() !== null) {
            $constraints[] = new Assert\Length(max: $this->maxLength());
        }

        return $constraints;
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return true;
    }

    /**
     * Maximum number of characters for free-text fields; null for other fields.
     */
    protected function maxLength(): ?int
    {
        return null;
    }

    protected function shouldUseNotBlankForRequired(): bool
    {
        return true;
    }

    /**
     * @return array<array<string, mixed>>
     */
    protected function commonSuluTextProps(string $prefixKey): array
    {
        return [
            [
                'name' => 'placeholder',
                'type' => 'text_line',
                'meta' => [
                    'title' => $prefixKey . '.placeholder',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'help',
                'type' => 'text_line',
                'meta' => [
                    'title' => $prefixKey . '.help',
                ],
                'colspan' => 6,
            ],
        ];
    }
}
