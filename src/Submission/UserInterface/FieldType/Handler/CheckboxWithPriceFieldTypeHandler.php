<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\IsTrue;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AdminFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class CheckboxWithPriceFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::CHECKBOX_WITH_PRICE;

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
                'name' => 'price',
                AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART,
                'type' => AdminFieldTypeInterface::MONEY_TYPE,
                'meta' => [
                    'title' => 'yiggle_hive.form.field.checkbox_with_price.price',
                ],
                'colspan' => 4,
                'params' => [
                    [
                        'name' => 'min',
                        'value' => '0',
                    ],
                    [
                        'name' => 'step',
                        'value' => '0.01',
                    ],
                ],
            ],
            [
                'name' => 'defaultChecked',
                'type' => 'checkbox',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.checkbox_with_price.default_checked',
                    'type' => 'toggler',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'receiptLabel',
                AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART,
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.receipt.label',
                ],
                'colspan' => 4,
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
        return 'su-euro';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_PRICE;
    }

    #[\Override]
    protected function shouldUseNotBlankForRequired(): bool
    {
        return false;
    }
}
