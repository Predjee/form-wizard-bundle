<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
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
final class IntegerFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, PrefillableFieldTypeInterface
{
    public const string KEY = CoreFieldType::INTEGER;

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
        return IntegerType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'min',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.integer.min',
                ],
                'colspan' => 6,
                'params' => [[
                    'name' => 'step',
                    'value' => '1',
                ]],
            ],
            [
                'name' => 'max',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.integer.max',
                ],
                'colspan' => 6,
                'params' => [[
                    'name' => 'step',
                    'value' => '1',
                ]],
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);

        $min = FieldConfig::of($config)->nullableInt('min');
        $max = FieldConfig::of($config)->nullableInt('max');

        if ($min !== null || $max !== null) {
            $constraints[] = NumberRangeConstraint::create($this->translator, $min, $max);
        }

        return $constraints;
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $attr = [
            'inputmode' => 'numeric',
        ];

        if (FieldConfig::of($config)->has('min')) {
            $attr['min'] = FieldConfig::of($config)->int('min');
        }
        if (FieldConfig::of($config)->has('max')) {
            $attr['max'] = FieldConfig::of($config)->int('max');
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
        if (preg_match('/^-?\d{1,9}$/D', $raw) !== 1) {
            return null;
        }
        $value = (int) $raw;
        if ((FieldConfig::of($config)->has('min') && $value < FieldConfig::of($config)->int('min')) || (FieldConfig::of($config)->has('max') && $value > FieldConfig::of($config)->int('max'))) {
            return null;
        }

        return $value;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-list-ol';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_BASIC;
    }
}
