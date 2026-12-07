<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\IsTrue;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class CheckboxFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::CHECKBOX;

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::IsChecked, ConditionOperator::IsNotChecked, ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return CheckboxType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'defaultChecked',
                'type' => 'checkbox',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.checkbox.default_checked',
                    'type' => 'toggler',
                ],
                'colspan' => 6,
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        return FieldConfig::of($config)->bool('required') ? [new IsTrue()] : [];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => false,
            'data' => FieldConfig::of($config)->bool('defaultChecked'),
        ];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        return $this->prefillBool($raw);
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-check';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }

    #[\Override]
    protected function shouldUseNotBlankForRequired(): bool
    {
        return false;
    }
}
