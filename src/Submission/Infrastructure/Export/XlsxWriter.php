<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Export;

use Yiggle\Hive\Submission\Application\Export\ExportAmount;

/**
 * Minimal streaming XLSX writer on top of ext-zip, so the bundle needs no spreadsheet library.
 * One sheet with a bold, frozen header row, filter buttons on the header, fitted column widths,
 * real dates and amounts. Text cells are stored as text, so they can never become formulas.
 *
 * @internal
 */
final class XlsxWriter
{
    private const int STYLE_HEADER = 1;

    private const int STYLE_DATE = 2;

    private const int STYLE_AMOUNT = 3;

    /**
     * The style of an amount by its currency's decimals; two decimals use STYLE_AMOUNT.
     */
    private const array STYLE_AMOUNT_BY_DECIMALS = [
        0 => 4,
        2 => self::STYLE_AMOUNT,
        3 => 5,
        4 => 6,
    ];

    /**
     * @var resource
     */
    private $rows;

    private readonly string $rowsPath;

    private int $rowCount = 0;

    private int $columnCount = 0;

    /**
     * @var array<int, int>
     */
    private array $widths = [];

    public function __construct(
        private readonly string $sheetName = 'Export',
    ) {
        $this->rowsPath = $this->tempFile();
        $rows = fopen($this->rowsPath, 'wb');
        if ($rows === false) {
            throw new \RuntimeException('Unable to open a temporary file for the XLSX export.');
        }
        $this->rows = $rows;
    }

    public static function isSupported(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    /**
     * @param list<string> $headers
     */
    public function addHeader(array $headers): void
    {
        $this->addRow($headers, self::STYLE_HEADER);
    }

    /**
     * @param list<string|int|float|\DateTimeInterface|ExportAmount|null> $cells
     */
    public function addRow(array $cells, int $style = 0): void
    {
        $row = ++$this->rowCount;
        $xml = '<row r="' . $row . '">';
        foreach (array_values($cells) as $index => $value) {
            $xml .= $this->cell($this->column($index) . $row, $value, $style, $index);
        }
        fwrite($this->rows, $xml . '</row>');
        $this->columnCount = max($this->columnCount, \count($cells));
    }

    /**
     * Writes the workbook and returns the path of the temporary .xlsx file; the caller removes it.
     */
    public function finish(): string
    {
        fclose($this->rows);

        $sheetPath = $this->tempFile();
        $sheet = fopen($sheetPath, 'wb');
        $rows = fopen($this->rowsPath, 'rb');
        if ($sheet === false || $rows === false) {
            throw new \RuntimeException('Unable to write the XLSX sheet.');
        }
        fwrite($sheet, $this->sheetHead());
        stream_copy_to_stream($rows, $sheet);
        fwrite($sheet, '</sheetData>' . ($this->hasFilter() ? '<autoFilter ref="' . $this->range() . '"/>' : '') . '</worksheet>');
        fclose($rows);
        fclose($sheet);
        unlink($this->rowsPath);

        $path = $this->tempFile();
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create the XLSX file.');
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->rootRelations());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelations());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($sheetPath);

        return $path;
    }

    private function cell(string $reference, string|int|float|\DateTimeInterface|ExportAmount|null $value, int $style, int $column): string
    {
        $styleAttribute = static fn (int $id): string => $id === 0 ? '' : ' s="' . $id . '"';

        if ($value === null || $value === '') {
            $this->measure($column, '');

            return $style === 0 ? '' : '<c r="' . $reference . '"' . $styleAttribute($style) . '/>';
        }
        if ($value instanceof \DateTimeInterface) {
            $this->measure($column, '00-00-0000 00:00');
            $serial = ((int) $value->format('U') + $value->getOffset()) / 86400 + 25569;

            return '<c r="' . $reference . '"' . $styleAttribute(self::STYLE_DATE) . '><v>' . $this->number($serial) . '</v></c>';
        }
        if ($value instanceof ExportAmount) {
            $this->measure($column, $value->format());

            return '<c r="' . $reference . '"' . $styleAttribute(self::STYLE_AMOUNT_BY_DECIMALS[$value->currency->fractionDigits] ?? self::STYLE_AMOUNT) . '><v>' . $this->number((float) $value->decimal()) . '</v></c>';
        }
        if (\is_int($value) || \is_float($value)) {
            $this->measure($column, (string) $value);

            return '<c r="' . $reference . '"' . $styleAttribute($style) . '><v>' . $this->number($value) . '</v></c>';
        }

        $text = $this->cleanText($value);
        $this->measure($column, $text, $style === self::STYLE_HEADER ? 4 : 0);

        return '<c r="' . $reference . '" t="inlineStr"' . $styleAttribute($style) . '><is><t xml:space="preserve">'
            . htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    }

    private function cleanText(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');

        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    private function measure(int $column, string $text, int $extra = 0): void
    {
        $longestLine = max(array_map(mb_strlen(...), explode("\n", $text)));
        $this->widths[$column] = max($this->widths[$column] ?? 0, $longestLine + $extra);
    }

    private function number(int|float $value): string
    {
        return rtrim(rtrim(\sprintf('%.10F', $value), '0'), '.');
    }

    private function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = \chr(65 + ($index - 1) % 26) . $name;
        }

        return $name;
    }

    private function hasFilter(): bool
    {
        return $this->columnCount > 0 && $this->rowCount > 0;
    }

    private function range(): string
    {
        return 'A1:' . $this->column($this->columnCount - 1) . $this->rowCount;
    }

    private function sheetHead(): string
    {
        $cols = '';
        foreach ($this->widths as $index => $width) {
            $cols .= \sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, min(60, max(8, $width + 2)));
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
            . '<sheetData>';
    }

    private function safeSheetName(): string
    {
        $name = trim((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $this->cleanText($this->sheetName)));

        return mb_substr($name !== '' ? $name : 'Export', 0, 31);
    }

    private function workbook(): string
    {
        $name = $this->safeSheetName();
        $definedNames = $this->hasFilter()
            ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'
                . htmlspecialchars("'" . str_replace("'", "''", $name) . "'!" . preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $this->range()), \ENT_XML1, 'UTF-8')
                . '</definedName></definedNames>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . htmlspecialchars($name, \ENT_XML1 | \ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets>'
            . $definedNames
            . '</workbook>';
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="dd-mm-yyyy hh:mm"/><numFmt numFmtId="165" formatCode="#,##0.000"/><numFmt numFmtId="166" formatCode="#,##0.0000"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hive_xlsx_');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary file for the XLSX export.');
        }

        return $path;
    }
}
