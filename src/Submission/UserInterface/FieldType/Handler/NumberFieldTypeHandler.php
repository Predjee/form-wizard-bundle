<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class NumberFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface, FieldTypePresentationInterface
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
                    'title' => 'yiggle_form_wizard.form.field.number.min',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'max',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.number.max',
                ],
                'colspan' => 4,
            ],
            [
                'name' => 'step',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.number.step',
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
            $constraints[] = new Assert\Range(
                minMessage: $this->translator->trans('yiggle_form_wizard.form.validation.range.min', [], 'yiggle_form_wizard'),
                maxMessage: $this->translator->trans('yiggle_form_wizard.form.validation.range.max', [], 'yiggle_form_wizard'),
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
