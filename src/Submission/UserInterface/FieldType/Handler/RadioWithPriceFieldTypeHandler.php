<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AdminFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class RadioWithPriceFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::RADIO_WITH_PRICE;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::IsOneOf, ConditionOperator::IsNoneOf];
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::YesNo;
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return ChoiceType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'yesLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.radio_with_price.yes_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'noLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.radio_with_price.no_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'receiptLabelYes',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.receipt.radio.yes_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'receiptLabelNo',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.receipt.radio.no_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'price',
                AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART,
                'type' => AdminFieldTypeInterface::MONEY_TYPE,
                'meta' => [
                    'title' => 'yiggle_hive.form.field.radio_with_price.price_cents',
                ],
                'colspan' => 6,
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
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $yesLabel = (FieldConfig::of($config)->nullableString('yesLabel') ?? $this->translator->trans('yiggle_hive.form.value.yes', [], 'yiggle_hive'));
        $noLabel = (FieldConfig::of($config)->nullableString('noLabel') ?? $this->translator->trans('yiggle_hive.form.value.no', [], 'yiggle_hive'));

        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'choices' => [
                $yesLabel => '1',
                $noLabel => '0',
            ],
            'expanded' => true,
            'multiple' => false,
        ];
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return true;
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $value = $this->prefillBool($raw);

        return $value === null ? null : ($value ? '1' : '0');
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-toggler-enabled';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }
}
