<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Form;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\ItemMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;

/**
 * Comparable array form of Sulu form metadata, for the settings metadata parity test (ADR 016).
 * Values that depend on the registered field types are replaced by a placeholder.
 */
final class FormMetadataSnapshot
{
    private const array VOLATILE_OPTIONS = ['field_types'];

    private function __construct()
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function of(FormMetadata $form, string $locale = 'en'): array
    {
        return self::items($form->getItems(), $locale);
    }

    /**
     * @param array<ItemMetadata> $items
     * @return list<array<string, mixed>>
     */
    private static function items(array $items, string $locale): array
    {
        return array_values(array_map(static fn (ItemMetadata $item): array => self::item($item, $locale), $items));
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(ItemMetadata $item, string $locale): array
    {
        $snapshot = [
            'name' => $item->getName(),
            'kind' => $item instanceof SectionMetadata ? 'section' : 'field',
            'label' => $item->getLabel($locale),
            'description' => $item->getDescription($locale),
            'colspan' => $item->getColSpan(),
            'visibleCondition' => $item->getVisibleCondition(),
            'disabledCondition' => $item->getDisabledCondition(),
        ];

        if ($item instanceof SectionMetadata) {
            return $snapshot + [
                'items' => self::items($item->getItems(), $locale),
            ];
        }

        \assert($item instanceof FieldMetadata);

        return $snapshot + [
            'type' => $item->getType(),
            'required' => $item->isRequired(),
            'defaultType' => $item->getDefaultType(),
            'options' => array_values(array_map(static fn (OptionMetadata $option): array => self::option($option, $locale), $item->getOptions())),
            'types' => array_values(array_map(static fn (FormMetadata $type): array => [
                'name' => $type->getKey(),
                'title' => $type->getTitles()[$locale] ?? null,
                'items' => self::items($type->getItems(), $locale),
            ], $item->getTypes())),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function option(OptionMetadata $option, string $locale): array
    {
        $value = $option->getValue();
        if (\is_array($value)) {
            $value = array_values(array_map(static fn (OptionMetadata $child): array => self::option($child, $locale), $value));
        } elseif (\in_array($option->getName(), self::VOLATILE_OPTIONS, true)) {
            $value = '<volatile>';
        }

        return [
            'name' => $option->getName(),
            'type' => $option->getType(),
            'value' => $value,
            'title' => $option->getTitle($locale),
        ];
    }
}
