<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * So a condition or an export filter offers the matching input.
 *
 * @api
 */
enum FieldValueKind: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Options = 'options';
    case YesNo = 'yes_no';
}
