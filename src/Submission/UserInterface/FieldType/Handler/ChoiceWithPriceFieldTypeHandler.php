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
use Yiggle\Hive\Form\Domain\FieldType\OptionSourceFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class ChoiceWithPriceFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface, OptionSourceFieldTypeInterface
{
    public const string KEY = CoreFieldType::CHOICE_WITH_PRICE;

    public function __construct(
        private readonly TranslatorInterface $translator,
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
        return FieldValueKind::Options;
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
                'name' => 'presentation',
                'type' => 'single_select',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.choice.presentation',
                ],
                'colspan' => 4,
                'params' => [
                    [
                        'name' => 'values',
                        'type' => 'collection',
                        'value' => [
                            [
                                'name' => 'select',
                                'title' => 'Select',
                            ],
                            [
                                'name' => 'radio',
                                'title' => 'Radio (expanded)',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'multiple',
                'type' => 'checkbox',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.choice.multiple',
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
            [
                'name' => 'options',
                'type' => 'block',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.choice.options_with_price',
                ],
                'types' => [
                    'option' => [
                        'meta' => [
                            'title' => 'yiggle_hive.form.field.choice.option',
                        ],
                        'properties' => [
                            [
                                'name' => 'label',
                                'type' => 'text_line',
                                'mandatory' => true,
                                'colspan' => 4,
                            ],
                            [
                                'name' => 'value',
                                'type' => 'text_line',
                                'mandatory' => true,
                                'colspan' => 4,
                            ],
                            [
                                'name' => 'price',
                                AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART,
                                'type' => AdminFieldTypeInterface::MONEY_TYPE,
                                'mandatory' => false,
                                'colspan' => 4,
                                'meta' => [
                                    'title' => 'yiggle_hive.form.field.choice.price',
                                ],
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
                                'name' => 'capacity',
                                'type' => 'hive_option_capacity',
                                'mandatory' => false,
                                'colspan' => 4,
                                'meta' => [
                                    'title' => 'yiggle_hive.form.field.choice.capacity',
                                ],
                                'params' => [
                                    [
                                        'name' => 'min',
                                        'value' => '0',
                                    ],
                                    [
                                        'name' => 'step',
                                        'value' => '1',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $settings = FieldConfig::of($config);
        $choices = [];
        foreach ($settings->options() as $option) {
            $choices[(string) $option['label']] = (string) $option['value'];
        }

        return [
            'required' => $settings->bool('required'),
            'choices' => $choices,
            'multiple' => $settings->bool('multiple'),
            'expanded' => $settings->string('presentation', 'select') === 'radio',
            'placeholder' => $this->translator->trans(
                'yiggle_hive.form.choice.select_option',
                [],
                'yiggle_hive'
            ),
            'empty_data' => null,
        ];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $allowed = array_map(static fn (array $option): string => (string) $option['value'], FieldConfig::of($config)->options());

        $values = array_values(array_unique(array_filter(array_map(trim(...), explode(',', $raw)), static fn (string $value): bool => $value !== '')));
        if ($values === [] || array_diff($values, $allowed) !== []) {
            return null;
        }

        if (FieldConfig::of($config)->bool('multiple')) {
            return $values;
        }

        return \count($values) === 1 ? $values[0] : null;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-list-ul';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }
}
