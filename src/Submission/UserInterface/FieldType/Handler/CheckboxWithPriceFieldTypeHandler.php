<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\IsTrue;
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
final class CheckboxWithPriceFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PriceAwareFieldTypeHandlerInterface, ReceiptTriggeringFieldTypeHandlerInterface, PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    use ConvertsMoney;

    public const string KEY = CoreFieldType::CHECKBOX_WITH_PRICE;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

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
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.checkbox_with_price.price',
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
                    'title' => 'yiggle_form_wizard.form.field.checkbox_with_price.default_checked',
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
    public function calculatePriceInCents(array $config, mixed $value): int
    {
        $checked = (bool) $value;
        if (! $checked) {
            return 0;
        }

        return $this->eurosToCents(FieldConfig::of($config)->get('price'));
    }

    #[\Override]
    public function getReceiptDescription(array $config, mixed $value): ?string
    {
        return $value ? FieldConfig::of($config)->nullableString('receiptLabel') ?? $this->translator->trans('yiggle_form_wizard.form.receipt.checkbox_label', [], 'yiggle_form_wizard') : null;
    }

    #[\Override]
    public function shouldTriggerReceiptUpdate(array $config): bool
    {
        return $this->eurosToCents(FieldConfig::of($config)->get('price')) > 0;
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
