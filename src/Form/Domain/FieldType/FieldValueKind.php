<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

/**
 * What kind of value a field holds, so a condition or an export filter offers the matching input: a text, a number,
 * a date, one of the field's options or yes/no.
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
