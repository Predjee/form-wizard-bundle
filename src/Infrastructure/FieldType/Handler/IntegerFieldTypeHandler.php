<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType]
final class IntegerFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface
{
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
    public function getKey(): string
    {
        return 'integer';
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
                    'title' => 'yiggle_form_wizard.admin.field.integer.min',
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
                    'title' => 'yiggle_form_wizard.admin.field.integer.max',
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
            $constraints[] = new Assert\Range(
                minMessage: $this->translator->trans('yiggle_form_wizard.admin.field.range.min', [], 'yiggle_form_wizard'),
                maxMessage: $this->translator->trans('yiggle_form_wizard.admin.field.range.max', [], 'yiggle_form_wizard'),
                min: $min,
                max: $max,
            );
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
}
