<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

/**
 * @internal Prevents spreadsheet applications from interpreting exported text as formulas.
 */
final readonly class CsvCellSanitizer
{
    private const array FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    public function sanitize(string $value): string
    {
        if ($value === '' || ! \in_array($value[0], self::FORMULA_PREFIXES, true)) {
            return $value;
        }

        return "'" . $value;
    }
}
