<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Tools\PHPStan\Types;

/**
 * @phpstan-import-type Config from Types
 */
interface ReceiptAwareFieldTypeHandlerInterface
{
    /**
     * @param Config $config
     */
    public function getReceiptDescription(array $config, mixed $value): ?string;
}
