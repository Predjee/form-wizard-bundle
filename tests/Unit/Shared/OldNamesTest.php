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
}
