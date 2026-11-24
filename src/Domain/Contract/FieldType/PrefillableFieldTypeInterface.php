<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\FieldType;

use Yiggle\FormWizardBundle\Support\PHPStan\Types;

/**
 * Field types whose answer can be filled in beforehand from a query parameter in the page link.
 * The link is untrusted input: return only values the field itself could have produced.
 *
 * @phpstan-import-type Config from Types
 */
interface PrefillableFieldTypeInterface
{
    /**
     * @param Config $config
     * @return mixed the model value for the form field, or null when the link value is not acceptable
     */
    public function prefillValue(array $config, string $raw): mixed;
}
