<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

/**
 * A field type whose options come with the type instead of from the editor, such as the country list. Conditions,
 * export filters and the definition check offer and accept exactly these values.
 *
 * @internal
 */
interface FixedOptionsFieldTypeInterface
{
    /**
     * Stored values in the order they are offered.
     *
     * @return list<string>
     */
    public function getFixedOptionValues(): array;

    public function getFixedOptionLabel(string $value, string $locale): string;
}
