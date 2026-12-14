<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;

/**
 * @internal Admin metadata for the condition builder (`hive_condition`) and client-generated ids (`hive_uuid`).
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
        $field->setType('hive_condition');
        $field->setColSpan(12);
        $field->setLabel($this->translator->trans(self::titleKey($scope), [], 'admin', $locale), $locale);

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
        $field->setType('hive_uuid');
        $field->setColSpan(12);

        return $field;
    }

    /**
     * Written out per scope, so a scope without a title fails here instead of showing its key.
     */
    private static function titleKey(string $scope): string
    {
        return match ($scope) {
            'step' => 'yiggle_hive.form.condition.step_title',
            'field' => 'yiggle_hive.form.condition.field_title',
            'row' => 'yiggle_hive.form.condition.row_title',
            'option' => 'yiggle_hive.form.condition.option_title',
            default => throw new \InvalidArgumentException(\sprintf('No condition title for scope "%s".', $scope)),
        };
    }
}
