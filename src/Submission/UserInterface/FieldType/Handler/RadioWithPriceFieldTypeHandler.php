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
final class RadioWithPriceFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PriceAwareFieldTypeHandlerInterface, ReceiptTriggeringFieldTypeHandlerInterface, PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    use ConvertsMoney;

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
                    'title' => 'yiggle_form_wizard.form.field.radio_with_price.yes_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'noLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.radio_with_price.no_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'receiptLabelYes',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.receipt.radio.yes_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'receiptLabelNo',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.receipt.radio.no_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'price',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.radio_with_price.price_cents',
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
        $yesLabel = (FieldConfig::of($config)->nullableString('yesLabel') ?? $this->translator->trans('yiggle_form_wizard.form.value.yes', [], 'yiggle_form_wizard'));
        $noLabel = (FieldConfig::of($config)->nullableString('noLabel') ?? $this->translator->trans('yiggle_form_wizard.form.value.no', [], 'yiggle_form_wizard'));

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
    public function calculatePriceInCents(array $config, mixed $value): int
    {
        return (string) $value === '1' ? $this->eurosToCents(FieldConfig::of($config)->get('price')) : 0;
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return true;
    }

    #[\Override]
    public function getReceiptDescription(array $config, mixed $value): ?string
    {
        if ((string) $value === '1') {
            return FieldConfig::of($config)->nullableString('receiptLabelYes') ?? $this->translator->trans('yiggle_form_wizard.form.receipt.radio_yes', [], 'yiggle_form_wizard');
        }
        if ((string) $value === '0') {
            return FieldConfig::of($config)->nullableString('receiptLabelNo') ?? $this->translator->trans('yiggle_form_wizard.form.receipt.radio_no', [], 'yiggle_form_wizard');
        }
        return null;
    }

    #[\Override]
    public function shouldTriggerReceiptUpdate(array $config): bool
    {
        return $this->eurosToCents(FieldConfig::of($config)->get('price')) > 0;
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
