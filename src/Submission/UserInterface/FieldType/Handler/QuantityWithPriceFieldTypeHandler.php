<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AdminFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\QuantityRange;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\NumberRangeConstraint;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * "Quantity × price", e.g. three tickets at € 15. The price always comes from the configuration and is
 * calculated in minor units: quantity × unit price. The quantity is validated against minimum, maximum and step.
 *
 * @internal
 */
#[AsFieldType(self::KEY)]
final class QuantityWithPriceFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::QUANTITY_WITH_PRICE;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Number;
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
                'title' => 'yiggle_hive.form.field.quantity_with_price.' . $title,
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
            [
                ...$number('price', 'price', '0', '0.01', 4),
                'type' => AdminFieldTypeInterface::MONEY_TYPE,
            ],
            [
                'name' => 'receiptLabel',
                AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART,
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.receipt.label',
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
        $range = QuantityRange::of($config);

        $constraints[] = NumberRangeConstraint::create($this->translator, $range->min, $range->max);
        if ($range->step > 1) {
            $constraints[] = new Assert\Callback(static function (mixed $value, $context) use ($range): void {
                if (\is_int($value) && ($value - $range->min) % $range->step !== 0) {
                    $context->buildViolation('This value is not valid.')->addViolation();
                }
            });
        }

        return $constraints;
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $range = QuantityRange::of($config);
        $default = FieldConfig::of($config)->nullableInt('defaultQuantity');

        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'data' => $default !== null ? max($range->min, min($range->max, $default)) : null,
            'attr' => [
                'inputmode' => 'numeric',
                'min' => $range->min,
                'max' => $range->max,
                'step' => $range->step,
            ],
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $raw = trim($raw);
        if (preg_match('/^\d{1,6}$/D', $raw) !== 1) {
            return null;
        }
        $value = (int) $raw;

        return QuantityRange::of($config)->accepts($value) ? $value : null;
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
}
