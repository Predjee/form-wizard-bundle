<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * Such as the country list. Conditions, export filters and the definition check offer and accept exactly these values.
 *
 * @api
 */
interface FixedOptionsFieldTypeInterface
{
    /**
     * In the order they are offered.
     *
     * @return list<string>
     */
    public function getFixedOptionValues(): array;

    public function getFixedOptionLabel(string $value, string $locale): string;
}
