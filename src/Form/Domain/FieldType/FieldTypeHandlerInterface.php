<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * Register it with `#[AsFieldType('key')]`; other contexts add optional parts under the same key.
 *
 * @api
 */
#[FieldTypePart(AsFieldType::TAG)]
interface FieldTypeHandlerInterface extends FieldTypeDefinitionInterface, AdminFieldTypeInterface
{
}
