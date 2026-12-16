<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * Such as a country code shown as its name. The inbox, export, mails and webhook display values use it; without it an
 * answer shows as stored, or as the label of its option.
 *
 * @phpstan-import-type Config from Types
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
