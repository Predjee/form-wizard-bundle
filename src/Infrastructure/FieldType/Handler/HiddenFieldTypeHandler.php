<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

/**
 * A value the visitor never sees or changes: a fixed value, or the value of the field's link parameter
 * (for example the campaign source). The server always sets it; a posted value is ignored.
 */
#[AsWizardFieldType]
final class HiddenFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface
{
    public const string KEY = 'hidden';

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::Contains];
    }

    #[\Override]
    public function getKey(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return HiddenType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'value',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.hidden.value',
                ],
                'colspan' => 6,
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => false,
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        return [];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        return $this->prefillText($raw);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function fixedValue(array $config): ?string
    {
        $value = FieldConfig::of($config)->nullableString('value');

        return $value === null ? null : $this->prefillText($value);
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return false;
    }

    /**
     * @return positive-int
     */
    #[\Override]
    protected function maxLength(): int
    {
        return 255;
    }
}
