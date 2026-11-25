<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

/**
 * Writes an export as a spreadsheet file (.xlsx).
 *
 * @internal
 */
interface SpreadsheetExportWriterInterface
{
    /**
     * False when the runtime lacks what the writer needs (ext-zip); the export then falls back to CSV.
     */
    public function isSupported(): bool;

    /**
     * Writes one sheet and returns the path of a temporary file; the caller removes it.
     *
     * @param list<string> $headers
     * @param iterable<list<string|int|float|\DateTimeInterface|ExportAmount|null>> $rows
     */
    public function write(string $title, array $headers, iterable $rows): string;
}
