<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

/**
 * An amount in an export row, so writers can store it as a number instead of formatted text.
 *
 * @internal
 */
final readonly class ExportAmount
{
    public function __construct(
        public int $cents,
    ) {
    }

    public function format(): string
    {
        return number_format($this->cents / 100, 2, ',', '.');
    }
}
