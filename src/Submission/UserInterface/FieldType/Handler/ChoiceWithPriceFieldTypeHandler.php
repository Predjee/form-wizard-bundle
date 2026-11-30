<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\ReceiptTriggeringFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Shared\Domain\Money\ConvertsMoney;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class ChoiceWithPriceFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PriceAwareFieldTypeHandlerInterface, ReceiptTriggeringFieldTypeHandlerInterface, PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    use ConvertsMoney;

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
                    'title' => 'yiggle_form_wizard.form.field.choice.presentation',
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
                    'title' => 'yiggle_form_wizard.form.field.choice.multiple',
                    'type' => 'toggler',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'receiptLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.receipt.label',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'options',
                'type' => 'block',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.choice.options_with_price',
                ],
                'types' => [
                    'option' => [
                        'meta' => [
                            'title' => 'yiggle_form_wizard.form.field.choice.option',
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
                                'type' => 'number',
                                'mandatory' => false,
                                'colspan' => 4,
                                'meta' => [
                                    'title' => 'yiggle_form_wizard.form.field.choice.price',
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
                                'type' => 'number',
                                'mandatory' => false,
                                'colspan' => 4,
                                'meta' => [
                                    'title' => 'yiggle_form_wizard.form.field.choice.capacity',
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
                'yiggle_form_wizard.form.choice.select_option',
                [],
                'yiggle_form_wizard'
            ),
            'empty_data' => null,
        ];
    }

    #[\Override]
    public function calculatePriceInCents(array $config, mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $selected = array_map(strval(...), is_array($value) ? $value : [$value]);

        $sum = 0;
        foreach (FieldConfig::of($config)->options() as $option) {
            if (in_array((string) $option['value'], $selected, true)) {
                $sum += $this->eurosToCents($option['price'] ?? 0);
            }
        }

        return $sum;
    }

    #[\Override]
    public function getReceiptDescription(array $config, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $selected = is_array($value) ? array_map(strval(...), $value) : [(string) $value];

        $labels = [];
        foreach (FieldConfig::of($config)->options() as $option) {
            if (in_array((string) $option['value'], $selected, true)) {
                $labels[] = (string) $option['label'];
            }
        }

        return $labels ? implode(', ', $labels) : null;
    }

    #[\Override]
    public function shouldTriggerReceiptUpdate(array $config): bool
    {
        return array_any(FieldConfig::of($config)->options(), fn (array $option): bool => $this->eurosToCents($option['price'] ?? 0) > 0);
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
