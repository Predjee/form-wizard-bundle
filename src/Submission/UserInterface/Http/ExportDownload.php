<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Http;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\Slugger\SluggerInterface;
use Yiggle\Hive\Submission\Application\Export\CsvCellSanitizer;
use Yiggle\Hive\Submission\Application\Export\ExportAmount;
use Yiggle\Hive\Submission\Application\Export\SpreadsheetExportWriterInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;

/**
 * Sends rows from the admin as a download: an Excel sheet where the runtime can write one, CSV otherwise. The CSV
 * opens in a spreadsheet as it is (UTF-8 mark, semicolons) and no cell can start a formula.
 *
 * @internal
 */
final readonly class ExportDownload
{
    public function __construct(
        private SpreadsheetExportWriterInterface $spreadsheets,
        private CsvCellSanitizer $cellSanitizer = new CsvCellSanitizer(),
        private ClockInterface $clock = new NativeClock(),
        private SluggerInterface $slugger = new AsciiSlugger(),
    ) {
    }

    /**
     * @param string $prefix what the file holds, such as `export` or `codes`
     * @param string $title the sheet title and the readable part of the file name
     * @param string $fallback the file name part when the title has no letters or digits
     * @param list<string> $headers
     * @param iterable<list<string|int|float|\DateTimeInterface|ExportAmount|null>> $rows
     */
    public function send(string $prefix, string $title, string $fallback, array $headers, iterable $rows, bool $spreadsheet = true): Response
    {
        if ($spreadsheet && $this->spreadsheets->isSupported()) {
            $response = new BinaryFileResponse($this->spreadsheets->write($title, $headers, $rows), Response::HTTP_OK, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ], false);
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename($prefix, $title, $fallback, 'xlsx'));
            $response->deleteFileAfterSend();

            return $response;
        }

        $response = new StreamedResponse(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'wb');
            if (! \is_resource($handle)) {
                throw new \RuntimeException('Unable to open the output stream for a CSV download.');
            }
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map($this->cellSanitizer->sanitize(...), $headers), ';', escape: '');
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn (mixed $cell): string => $this->cellSanitizer->sanitize(self::text($cell)), $row), ';', escape: '');
            }
            fclose($handle);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $this->filename($prefix, $title, $fallback, 'csv'),
        ));

        return $response;
    }

    private static function text(string|int|float|\DateTimeInterface|ExportAmount|null $cell): string
    {
        return match (true) {
            $cell === null => '',
            \is_int($cell), \is_float($cell) => (string) $cell,
            $cell instanceof \DateTimeInterface => SubmissionCsvExporter::formatCell(\DateTimeImmutable::createFromInterface($cell)),
            default => SubmissionCsvExporter::formatCell($cell),
        };
    }

    private function filename(string $prefix, string $title, string $fallback, string $extension): string
    {
        $slug = $this->slugger->slug($title)->lower()->toString();

        return \sprintf('%s_%s_%s.%s', $prefix, $slug !== '' ? $slug : $fallback, $this->clock->now()->format('Ymd'), $extension);
    }
}
