<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * So writers can store it as a number instead of text.
 *
 * @internal
 */
final readonly class ExportAmount
{
    public function __construct(
        public int $minor,
        public Currency $currency,
    ) {
    }

    /**
     * A decimal comma, as the export has always written it.
     */
    public function format(): string
    {
        return number_format((float) $this->decimal(), $this->currency->fractionDigits, ',', '.');
    }

    public function decimal(): string
    {
        return $this->currency->toDecimal($this->minor);
    }
}
