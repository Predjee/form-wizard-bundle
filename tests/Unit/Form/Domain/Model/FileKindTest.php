<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Model\FileKind;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

final class FileKindTest extends TestCase
{
    /**
     * @param list<string> $kinds
     */
    #[DataProvider('cases')]
    public function testAccepts(array $kinds, string $mime, string $extension, bool $expected): void
    {
        self::assertSame($expected, FileKind::accepts(FileKind::listFrom($kinds), $mime, $extension));
    }

    /**
     * @return iterable<string, array{list<string>, string, string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'pdf' => [['pdf'], 'application/pdf', 'pdf', true];
        yield 'image not allowed' => [['pdf'], 'image/png', 'png', false];
        yield 'svg is never an image' => [['images'], 'image/svg+xml', 'svg', false];
        yield 'text named pdf' => [['pdf'], 'text/plain', 'pdf', false];
        yield 'docx sniffed as zip' => [['office'], 'application/zip', 'docx', true];
        yield 'plain zip' => [['office'], 'application/zip', 'zip', false];
        yield 'nothing chosen means all kinds' => [[], 'image/jpeg', 'jpg', true];
    }

    public function testReferencesKeepSafeNamesAndRejectForeignIds(): void
    {
        $file = FileReference::create("../../etc/pa\x00ss<wd>.pdf", 10, 'application/pdf');

        self::assertSame('passwd.pdf', $file->name);
        self::assertMatchesRegularExpression(FileReference::ID_PATTERN, $file->id);
        self::assertNull(FileReference::fromArray([
            'id' => '../tmp/x',
            'name' => 'x',
        ]));
        self::assertTrue(FileReference::isList([$file->toArray()]));
        self::assertFalse(FileReference::isList(['a', 'b']));
    }
}
