<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The core asks the money contexts instead of reading their switch: only the service files that load or skip a money
 * context, the one that publishes the switch, and the setup check that warns when it is off while forms took payments
 * (nothing of a money context runs then to warn), read it.
 */
final class CommerceSwitchTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const string SWITCH = "/\\['commerce'\\]\\['enabled'\\]|\\\$commerce\\['enabled'\\]|commerce\\.enabled'/";

    private const array READERS = [
        'config/services/shared.php',
        'config/services/pricing.php',
        'config/services/discount.php',
        'config/services/tax.php',
        'config/services/payment.php',
        'config/services/ordering.php',
        'src/Shared/Infrastructure/Check/MoneyOffCheck.php',
    ];

    public function testOnlyTheMoneyContextServiceFilesReadTheSwitch(): void
    {
        $root = (string) realpath(self::ROOT);
        $readers = [];
        foreach (new Finder()->files()->name('*.php')->in([$root . '/src', $root . '/config']) as $file) {
            if (preg_match(self::SWITCH, $file->getContents()) === 1) {
                $readers[] = substr($file->getRealPath(), \strlen($root) + 1);
            }
        }
        sort($readers);
        $expected = self::READERS;
        sort($expected);

        self::assertSame($expected, $readers);
    }
}
