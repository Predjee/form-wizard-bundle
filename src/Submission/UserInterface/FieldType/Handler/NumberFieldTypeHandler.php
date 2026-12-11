<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\NumberRangeConstraint;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class NumberFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::NUMBER;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::GreaterThan, ConditionOperator::LessThan];
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Number;
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return NumberType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'min',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.number.min',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'max',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.number.max',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'step',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.number.step',
                ],
                'colspan' => 4,
                'params' => [[
                    'name' => 'step',
                    'value' => '0.01',
                ]],
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);

        $min = FieldConfig::of($config)->nullableFloat('min');
        $max = FieldConfig::of($config)->nullableFloat('max');

        if ($min !== null || $max !== null) {
            $constraints[] = NumberRangeConstraint::create($this->translator, $min, $max);
        }

        return $constraints;
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $attr = [
            'inputmode' => 'decimal',
        ];
        if (FieldConfig::of($config)->has('min')) {
            $attr['min'] = FieldConfig::of($config)->float('min');
        }
        if (FieldConfig::of($config)->has('max')) {
            $attr['max'] = FieldConfig::of($config)->float('max');
        }
        if (FieldConfig::of($config)->has('step')) {
            $attr['step'] = FieldConfig::of($config)->float('step');
        }

        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'attr' => $attr,
        ];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $raw = trim($raw);
        if (! is_numeric($raw) || \strlen($raw) > 20) {
            return null;
        }
        $value = (float) $raw;
        if ((FieldConfig::of($config)->has('min') && $value < FieldConfig::of($config)->float('min')) || (FieldConfig::of($config)->has('max') && $value > FieldConfig::of($config)->float('max'))) {
            return null;
        }

        return $value;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-percent';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_BASIC;
    }
}
