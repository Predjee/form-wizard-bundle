<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * A field type whose stored answer reads differently for people, such as a country code shown as its name or a stored
 * date shown as a date. The inbox, export, mails and webhook display values use it; without it an answer shows as
 * stored, or as the label of its option.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface AnswerDisplayInterface
{
    /**
     * @param Config $config
     * @return mixed a scalar, a \DateTimeInterface or a \Stringable; the stored value when it cannot be read
     */
    public function displayValue(array $config, mixed $value): mixed;
}
