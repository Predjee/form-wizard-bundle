<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;

/**
 * Base implementation of a field type with the defaults of every part; extend it for own field types.
 *
 * @api
 */
abstract class AbstractFieldTypeHandler implements FieldTypeHandlerInterface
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

        if (FieldConfig::of($config)->bool('required') && $this->shouldUseNotBlankForRequired()) {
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

    #[\Override]
    public function takesAnswers(): bool
    {
        return true;
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Text;
    }

    #[\Override]
    public function getFieldRoles(): array
    {
        return [];
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-pen';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_ADVANCED;
    }

    /**
     * Maximum number of characters for free-text fields; null for other fields.
     *
     * @return positive-int|null
     */
    protected function maxLength(): ?int
    {
        return null;
    }

    /**
     * A link value as plain text: trimmed, without control characters and within the field's length limit.
     */
    protected function prefillText(string $raw): ?string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $raw));
        if ($value === '' || mb_strlen($value) > ($this->maxLength() ?? 255)) {
            return null;
        }

        return $value;
    }

    /**
     * A link value as a yes/no answer; anything else is not acceptable.
     */
    protected function prefillBool(string $raw): ?bool
    {
        return match (mb_strtolower(trim($raw))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => null,
        };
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
