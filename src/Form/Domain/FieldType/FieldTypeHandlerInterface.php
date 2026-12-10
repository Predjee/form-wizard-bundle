<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * A field type of the core: its definition, its website field and its admin settings. Register it with
 * `#[AsFieldType('key')]`; other contexts add optional parts under the same key.
 *
 * @api
 */
#[FieldTypePart(AsFieldType::TAG)]
interface FieldTypeHandlerInterface extends FieldTypeDefinitionInterface, WebsiteFieldTypeInterface, AdminFieldTypeInterface
{
}
