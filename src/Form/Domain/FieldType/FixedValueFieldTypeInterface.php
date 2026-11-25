<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Tools\PHPStan\Types;

/**
 * Field types whose value the server always sets: the link value when there is one, else this fixed value.
 * A posted value is ignored.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface FixedValueFieldTypeInterface extends PrefillableFieldTypeInterface
{
    /**
     * @param Config $config
     */
    public function fixedValue(array $config): ?string;
}
