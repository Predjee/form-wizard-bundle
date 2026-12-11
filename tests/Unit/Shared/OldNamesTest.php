<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The bundle has one product name: no name from before Yiggle Hive (`wizard`, `fw-`/`fw_`, `yw-`/`yw_`) comes back in
 * what a host or a contributor reads.
 */
final class OldNamesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const array SHIPPED = ['src', 'assets', 'config', 'templates', 'translations'];

    private const string OLD_NAME = '/[Ww]izard|WIZARD|(?<![A-Za-z0-9_])(?:fw|yw|FW|YW)[-_]|\b(?:fw|yw)[A-Z]/';

    private const string OLD_PREFIX = '/(?<![A-Za-z0-9_])(?:fw|yw)[-_]|\bFW_/';

    /**
     * Doctrine matches the released migrations by this namespace, so it keeps the old name.
     */
    private const string RELEASED_MIGRATIONS = '/Yiggle\\\\+FormWizardBundle\\\\+Migrations/';

    public function testNoShippedFileUsesANameFromBeforeYiggleHive(): void
    {
        $finder = new Finder()->files()->in(array_map(static fn (string $dir): string => self::ROOT . '/' . $dir, self::SHIPPED))
            ->exclude('node_modules');

        $found = [];
        foreach ($finder as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                $line = (string) preg_replace(self::RELEASED_MIGRATIONS, '', $line);
                if (preg_match(self::OLD_NAME, $line, $match) === 1) {
                    $found[] = \sprintf('%s:%d: %s', substr($file->getPathname(), \strlen(self::ROOT) + 1), $number + 1, $match[0]);
                }
            }
            if (preg_match(self::OLD_NAME, $file->getFilename()) === 1) {
                $found[] = substr($file->getPathname(), \strlen(self::ROOT) + 1);
            }
        }

        self::assertSame([], $found, 'Name it after Yiggle Hive or after what it is.');
    }

    /**
     * Tests, CI and contributor docs use the Hive prefix too; only the released migrations, their 0.5 fixtures and
     * the tests that load them name the old tables.
     */
    public function testNoTestOrToolUsesTheOldPrefix(): void
    {
        $finder = new Finder()->files()->in([self::ROOT . '/tests', self::ROOT . '/.github'])
            ->exclude(['node_modules', 'Fixtures/Migration', 'Integration/Migration', 'Support/Migration'])
            ->notName('OldNamesTest.php')
            ->append(array_map(static fn (string $file): string => self::ROOT . '/' . $file, ['CONTRIBUTING.md', 'docs/developer/testing.md']));

        $found = [];
        foreach ($finder as $file) {
            $path = substr((string) $file, \strlen(self::ROOT) + 1);
            foreach (explode("\n", (string) file_get_contents((string) $file)) as $number => $line) {
                if (preg_match(self::OLD_PREFIX, $line, $match) === 1) {
                    $found[] = \sprintf('%s:%d: %s', $path, $number + 1, $match[0]);
                }
            }
            if (preg_match(self::OLD_PREFIX, basename($path)) === 1) {
                $found[] = $path;
            }
        }

        self::assertSame([], $found, 'Use the hive prefix.');
    }
}
