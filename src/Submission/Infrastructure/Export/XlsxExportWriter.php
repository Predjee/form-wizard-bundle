<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Export;

use Yiggle\Hive\Submission\Application\Export\SpreadsheetExportWriterInterface;

/**
 * @internal
 */
final readonly class XlsxExportWriter implements SpreadsheetExportWriterInterface
{
    #[\Override]
    public function isSupported(): bool
    {
        return XlsxWriter::isSupported();
    }

    #[\Override]
    public function write(string $title, array $headers, iterable $rows): string
    {
        $writer = new XlsxWriter($title);
        $writer->addHeader($headers);
        foreach ($rows as $row) {
            $writer->addRow($row);
        }

        return $writer->finish();
    }
}
