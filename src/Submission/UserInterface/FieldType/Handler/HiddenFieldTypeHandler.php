<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FixedValueFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * A value the visitor never sees or changes: a fixed value, or the value of the field's link parameter
 * (for example the campaign source). The server always sets it; a posted value is ignored.
 *
 * @internal
 */
#[AsWizardFieldType(self::KEY)]
final class HiddenFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FixedValueFieldTypeInterface, FieldTypePresentationInterface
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
                    'title' => 'yiggle_form_wizard.form.field.hidden.value',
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

    #[\Override]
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

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-hide';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_ADVANCED;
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
