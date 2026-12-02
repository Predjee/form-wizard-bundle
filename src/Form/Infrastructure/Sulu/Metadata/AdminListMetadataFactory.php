<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\FieldDescriptor;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldMetadata as EntityFieldMetadata;
use Sulu\Component\Rest\ListBuilder\Metadata\SinglePropertyMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListColumn;

/**
 * The only place that turns admin lists into Sulu list metadata and field descriptors (ADR 016).
 *
 * @internal
 */
final readonly class AdminListMetadataFactory
{
    private const string DOMAIN = 'admin';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function metadata(AdminListBuilder $list, string $locale): ListMetadata
    {
        $metadata = new ListMetadata();
        foreach ($list->columns() as $column) {
            $field = new FieldMetadata($column->name());
            $field->setLabel($this->translator->trans(self::translation($column), [], self::DOMAIN, $locale));
            $field->setType($column->columnType());
            $field->setVisibility($column->visibilityMode());
            $field->setSortable($column->isSortable());
            $field->setTransformerTypeParameters(null);
            $field->setFilterType($column->filterType() ?? '');
            $field->setFilterTypeParameters(self::filterParameters($column));
            $field->setWidth(self::width($column));
            $metadata->addField($field);
        }

        return $metadata;
    }

    /**
     * Field descriptors for Sulu's list builder; Doctrine ones when the list has an entity.
     *
     * @return array<string, FieldDescriptorInterface>
     */
    public function fieldDescriptors(AdminListBuilder $list): array
    {
        $entity = $list->entityClass();
        $descriptors = [];
        foreach ($list->columns() as $column) {
            $searchability = $column->isSearchable() ? FieldDescriptorInterface::SEARCHABILITY_YES : FieldDescriptorInterface::SEARCHABILITY_NEVER;
            $descriptor = $entity === null
                ? new FieldDescriptor($column->name(), self::translation($column), $column->visibilityMode(), $searchability, $column->columnType(), $column->isSortable(), self::width($column))
                : new DoctrineFieldDescriptor($column->mappedField() ?? $column->name(), $column->name(), $entity, self::translation($column), [], $column->visibilityMode(), $searchability, $column->columnType(), $column->isSortable(), self::width($column));
            $descriptor->setMetadata(self::propertyMetadata($column, $searchability, $entity));
            $descriptors[$column->name()] = $descriptor;
        }

        return $descriptors;
    }

    /**
     * Sulu's list builder reads visibility and the filter type from here.
     */
    private static function propertyMetadata(AdminListColumn $column, string $searchability, ?string $entity): SinglePropertyMetadata
    {
        $property = new SinglePropertyMetadata($column->name());
        $property->setTranslation(self::translation($column));
        $property->setVisibility($column->visibilityMode());
        $property->setSearchability($searchability);
        $property->setType($column->columnType());
        $property->setSortable($column->isSortable());
        $property->setFilterType($column->filterType() ?? '');
        $parameters = self::filterParameters($column);
        if ($parameters !== null) {
            $property->setFilterTypeParameters($parameters);
        }
        $property->setWidth(self::width($column));
        if ($entity !== null) {
            $property->setField(new EntityFieldMetadata($column->mappedField() ?? $column->name(), $entity));
        }

        return $property;
    }

    /**
     * Sulu falls back to the capitalised name for a column without a label.
     */
    private static function translation(AdminListColumn $column): string
    {
        return $column->label() ?? ucfirst($column->name());
    }

    private static function width(AdminListColumn $column): string
    {
        return $column->isShrunk() ? FieldDescriptorInterface::WIDTH_SHRINK : FieldDescriptorInterface::WIDTH_AUTO;
    }

    /**
     * @return array{options: array<string, string>}|null
     */
    private static function filterParameters(AdminListColumn $column): ?array
    {
        $options = $column->selectOptions();

        return $options === null ? null : [
            'options' => $options,
        ];
    }
}
