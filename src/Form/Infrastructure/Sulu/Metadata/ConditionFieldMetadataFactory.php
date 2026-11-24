<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;

/**
 * @internal Admin metadata for the condition builder (`fw_condition`) and client-generated ids (`fw_uuid`).
 */
final readonly class ConditionFieldMetadataFactory
{
    public function __construct(
        private ConditionFieldTypes $fieldTypes,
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
        $option->setValue(json_encode($this->fieldTypes->all(), \JSON_THROW_ON_ERROR));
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
}
