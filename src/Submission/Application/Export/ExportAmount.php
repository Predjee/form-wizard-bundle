<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Yiggle\Hive\Shared\Domain\Money\Currency;

/**
 * An amount in an export row, so writers can store it as a number instead of formatted text.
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
     * The amount with the currency's decimals and a decimal comma, as the export has always written it.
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
