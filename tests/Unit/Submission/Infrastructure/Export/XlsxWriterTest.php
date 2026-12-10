<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Infrastructure\Export;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Application\Export\ExportAmount;
use Yiggle\Hive\Submission\Infrastructure\Export\XlsxWriter;

#[RequiresPhpExtension('zip')]
final class XlsxWriterTest extends TestCase
{
    public function testWritesAFilterableSheetWithTypedCells(): void
    {
        $writer = new XlsxWriter('Inschrijving: scholen/2026');
        $writer->addHeader(['Datum', 'Naam', 'Totaal']);
        $writer->addRow([new \DateTimeImmutable('2026-03-01 10:30'), '=HYPERLINK("x")', new ExportAmount(1250, Currency::of('EUR'))]);
        $path = $writer->finish();

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($path);

        self::assertStringContainsString('<autoFilter ref="A1:C2"/>', $sheet);
        self::assertStringContainsString('state="frozen"', $sheet);
        // A formula-like answer stays text: it is an inline string, never a <f> element.
        self::assertStringContainsString('t="inlineStr"', $sheet);
        self::assertStringNotContainsString('<f>', $sheet);
        self::assertStringContainsString('<v>12.5</v>', $sheet);
        self::assertStringContainsString('name="Inschrijving  scholen 2026"', $workbook);
        self::assertStringContainsString('_xlnm._FilterDatabase', $workbook);
    }

    public function testStripsCharactersThatAreInvalidInXml(): void
    {
        $writer = new XlsxWriter();
        $writer->addRow(["a\x01b"]);
        $path = $writer->finish();

        $zip = new \ZipArchive();
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        self::assertStringContainsString('>ab</t>', $sheet);
    }
}
