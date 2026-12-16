<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * The link value when there is one, else this fixed value; a posted value is ignored.
 *
 * @phpstan-import-type Config from Types
 * @api
 */
interface FixedValueFieldTypeInterface extends PrefillableFieldTypeInterface
{
    /**
     * @param Config $config
     */
    public function fixedValue(array $config): ?string;
}
