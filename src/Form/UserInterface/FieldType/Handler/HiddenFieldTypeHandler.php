<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Form\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * A value the visitor never sees or changes: a fixed value, or the value of the field's link parameter
 * (for example the campaign source). The server always sets it; a posted value is ignored.
 */
#[AsWizardFieldType(self::KEY)]
final class HiddenFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::HIDDEN;

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::Contains];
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
