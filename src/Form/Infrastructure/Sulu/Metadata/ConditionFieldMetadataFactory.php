<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\FieldType\Handler\RadioWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Infrastructure\FieldType\WizardFieldTypeRegistry;

/**
 * @internal Admin metadata for the condition builder (`fw_condition`) and client-generated ids (`fw_uuid`).
 */
final readonly class ConditionFieldMetadataFactory
{
    public function __construct(
        private WizardFieldTypeRegistry $registry,
        private TranslatorInterface $translator,
    ) {
    }

    public function createConditionField(string $scope, string $locale): FieldMetadata
    {
        $field = new FieldMetadata('conditions');
        $field->setType('fw_condition');
        $field->setColSpan(12);
        $field->setLabel($this->translator->trans('yiggle_form_wizard.admin.condition.' . $scope . '_title', [], 'admin', $locale), $locale);

        $option = new OptionMetadata();
        $option->setName('field_types');
        $option->setType('string');
        $option->setValue(json_encode($this->fieldTypes(), \JSON_THROW_ON_ERROR));
        $field->addOption($option);

        $scopeOption = new OptionMetadata();
        $scopeOption->setName('scope');
        $scopeOption->setType('string');
        $scopeOption->setValue($scope);
        $field->addOption($scopeOption);

        return $field;
    }

    public function createIdField(): FieldMetadata
    {
        $field = new FieldMetadata('id');
        $field->setType('fw_uuid');
        $field->setColSpan(12);

        return $field;
    }

    /**
     * @return array<string, array{operators: list<string>, values: string}>
     */
    public function fieldTypes(): array
    {
        $types = [];
        foreach ($this->registry->all() as $key => $handler) {
            $types[$key] = [
                'operators' => array_map(
                    static fn (ConditionOperator $operator): string => $operator->value,
                    array_values($handler->getSupportedConditionOperators()),
                ),
                'values' => $this->valueKind($key, $handler),
            ];
        }

        return $types;
    }

    private function valueKind(string $key, WizardFieldTypeHandlerInterface $handler): string
    {
        $symfonyType = $handler->getSymfonyType();

        return match (true) {
            $key === RadioWithPriceFieldTypeHandler::KEY => 'yes_no',
            is_a($symfonyType, ChoiceType::class, true) => 'options',
            is_a($symfonyType, NumberType::class, true), is_a($symfonyType, IntegerType::class, true) => 'number',
            is_a($symfonyType, DateType::class, true) => 'date',
            default => 'text',
        };
    }
}
