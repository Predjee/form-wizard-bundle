<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\ItemizedPriceFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceItem;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\ReceiptTriggeringFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Shared\Domain\Money\ConvertsMoney;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\NumberRangeConstraint;

/**
 * "Quantity × price", e.g. three tickets at € 15. The price always comes from the configuration and is
 * calculated in cents: quantity × unit price. The quantity is validated against minimum, maximum and step.
 *
 * @internal
 */
#[AsWizardFieldType(self::KEY)]
final class QuantityWithPriceFieldTypeHandler extends AbstractWizardFieldTypeHandler implements ItemizedPriceFieldTypeHandlerInterface, ReceiptTriggeringFieldTypeHandlerInterface, PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    use ConvertsMoney;

    public const string KEY = CoreFieldType::QUANTITY_WITH_PRICE;

    /**
     * Upper bound when the editor sets no maximum, so a typo can never order thousands of items.
     */
    private const int DEFAULT_MAX = 100;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return IntegerType::class;
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::Is, ConditionOperator::IsNot, ConditionOperator::GreaterThan, ConditionOperator::LessThan, ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        $number = static fn (string $name, string $title, string $min, string $step, int $colspan = 3): array => [
            'name' => $name,
            'type' => 'number',
            'meta' => [
                'title' => 'yiggle_form_wizard.form.field.quantity_with_price.' . $title,
            ],
            'colspan' => $colspan,
            'params' => [
                [
                    'name' => 'min',
                    'value' => $min,
                ],
                [
                    'name' => 'step',
                    'value' => $step,
                ],
            ],
        ];

        return [
            $number('price', 'price', '0', '0.01', 4),
            [
                'name' => 'receiptLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.receipt.label',
                ],
                'colspan' => 8,
            ],
            $number('minQuantity', 'min', '0', '1'),
            $number('maxQuantity', 'max', '1', '1'),
            $number('step', 'step', '1', '1'),
            $number('defaultQuantity', 'default', '0', '1'),
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);
        [$min, $max, $step] = $this->bounds($config);

        $constraints[] = NumberRangeConstraint::create($this->translator, $min, $max);
        if ($step > 1) {
            $constraints[] = new Assert\Callback(static function (mixed $value, $context) use ($min, $step): void {
                if (\is_int($value) && ($value - $min) % $step !== 0) {
                    $context->buildViolation('This value is not valid.')->addViolation();
                }
            });
        }

        return $constraints;
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        [$min, $max, $step] = $this->bounds($config);
        $default = FieldConfig::of($config)->nullableInt('defaultQuantity');

        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'data' => $default !== null ? max($min, min($max, $default)) : null,
            'attr' => [
                'inputmode' => 'numeric',
                'min' => $min,
                'max' => $max,
                'step' => $step,
            ],
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function calculatePriceInCents(array $config, mixed $value): int
    {
        return array_sum(array_map(static fn (PriceItem $item): int => $item->totalCents(), $this->priceItems($config, $value)));
    }

    #[\Override]
    public function priceItems(array $config, mixed $value): array
    {
        $quantity = $this->quantity($value);
        [, $max] = $this->bounds($config);
        $unitCents = max(0, $this->eurosToCents(FieldConfig::of($config)->get('price')));
        if ($quantity <= 0 || $quantity > $max || $unitCents === 0) {
            return [];
        }

        return [new PriceItem($quantity, $unitCents, description: $this->getReceiptDescription($config, $value))];
    }

    #[\Override]
    public function getReceiptDescription(array $config, mixed $value): ?string
    {
        $quantity = $this->quantity($value);
        if ($quantity <= 0) {
            return null;
        }

        // The receipt shows the label and the amount in the form's currency; the description adds "3 × 15,00".
        return \sprintf('%d × %s', $quantity, number_format(max(0, $this->eurosToCents(FieldConfig::of($config)->get('price'))) / 100, 2, ',', '.'));
    }

    #[\Override]
    public function shouldTriggerReceiptUpdate(array $config): bool
    {
        return $this->eurosToCents(FieldConfig::of($config)->get('price')) > 0;
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $raw = trim($raw);
        if (preg_match('/^\d{1,6}$/D', $raw) !== 1) {
            return null;
        }
        [$min, $max, $step] = $this->bounds($config);
        $value = (int) $raw;
        if ($value < $min || $value > $max || ($step > 1 && ($value - $min) % $step !== 0)) {
            return null;
        }

        return $value;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-plus-circle';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_PRICE;
    }

    /**
     * @param array<string, mixed> $config
     * @return array{int, int, int}
     */
    private function bounds(array $config): array
    {
        $settings = FieldConfig::of($config);
        $min = max(0, $settings->int('minQuantity'));
        $max = max(1, $settings->int('maxQuantity', self::DEFAULT_MAX));
        $step = max(1, $settings->int('step', 1));

        return [$min, max($min, $max), $step];
    }

    private function quantity(mixed $value): int
    {
        return \is_int($value) || (\is_string($value) && ctype_digit($value)) ? (int) $value : 0;
    }
}
