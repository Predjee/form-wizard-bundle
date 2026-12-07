<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface ReceiptAwareFieldTypeHandlerInterface
{
    /**
     * @param Config $config
     */
    public function getReceiptDescription(array $config, mixed $value): ?string;
}
