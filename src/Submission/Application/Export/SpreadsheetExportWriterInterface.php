<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

/**
 * @internal
 */
interface SpreadsheetExportWriterInterface
{
    /**
     * False without ext-zip; the export then falls back to CSV.
     */
    public function isSupported(): bool;

    /**
     * The caller removes the temporary file.
     *
     * @param list<string> $headers
     * @param iterable<list<string|int|float|\DateTimeInterface|ExportAmount|null>> $rows
     */
    public function write(string $title, array $headers, iterable $rows): string;
}
