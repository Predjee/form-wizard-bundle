<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Form\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Infrastructure\FieldType\AsWizardFieldType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class TextFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface
{
    public const string KEY = 'text';

    #[\Override]
    public function getSymfonyType(): string
    {
        return TextType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            ...$this->commonSuluTextProps('yiggle_form_wizard.admin.field.text'),
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'attr' => [
                'placeholder' => FieldConfig::of($config)->string('placeholder'),
            ],
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::Contains];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        return $this->prefillText($raw);
    }

    /**
     * @return positive-int
     */
    #[\Override]
    protected function maxLength(): int
    {
        return 255;
    }
}
