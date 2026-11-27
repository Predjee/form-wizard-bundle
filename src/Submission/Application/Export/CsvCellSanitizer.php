<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

/**
 * @internal Prevents spreadsheet applications from interpreting exported text as formulas.
 */
final readonly class CsvCellSanitizer
{
    /**
     * Excel also reads the full-width forms of = + - @ as formula starts.
     */
    private const string FORMULA_START = '/^[=+\-@\t\r\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u';

    public function sanitize(string $value): string
    {
        return preg_match(self::FORMULA_START, $value) === 1 ? "'" . $value : $value;
    }
}
