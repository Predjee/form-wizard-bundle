<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Every translation exists in English and Dutch, and none is left behind when the code that showed it goes.
 */
final class TranslationKeysTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const array CODE = ['src', 'assets', 'config', 'templates'];

    /**
     * Keys put together at runtime from a prefix and a value, so neither the key nor its last part is in the code.
     */
    private const array BUILT_AT_RUNTIME = [
        '/^sulu_activity\./',
        '/^yiggle_hive\.form\.mail_variables\.group_/',
        '/^yiggle_hive\.form\.condition\.send_/',
        '/^yiggle_hive\.form\.builder\.problems\.[a-z_]+_in_group$/',
        '/^yiggle_hive\.submission\.export\.format_/',
        '/^yiggle_hive\.submission\.inbox\.filter\.(when|token|handled|handled_choice)_[a-z]+$/',
        '/^yiggle_hive\.submission\.capacity\.[a-z_]+_(title|text)$/',
        '/^yiggle_hive\.commerce\.discount_codes\.kind_[a-z_]+_info$/',
        '/^yiggle_hive\.webhook\.card\.when_/',
        '/^yiggle_hive\.webhook\.card\.outcome\.[a-z_]+_at$/',
    ];

    /**
     * Names in the `yiggle_hive.` namespace that are services, parameters or views, not translations.
     */
    private const array NOT_TRANSLATED = [
        'yiggle_hive.commerce.invoice.search_resource',
        'yiggle_hive.test_mail',
    ];

    private static ?string $code = null;

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'admin' => ['admin'];
        yield 'yiggle_hive' => ['yiggle_hive'];
    }

    #[DataProvider('domains')]
    public function testEnglishAndDutchHaveTheSameKeys(string $domain): void
    {
        $english = array_keys(self::keys($domain, 'en'));
        $dutch = array_keys(self::keys($domain, 'nl'));

        self::assertSame([], array_values(array_diff($english, $dutch)), 'Missing in Dutch.');
        self::assertSame([], array_values(array_diff($dutch, $english)), 'Missing in English.');
    }

    #[DataProvider('domains')]
    public function testEveryKeyIsUsed(string $domain): void
    {
        $unused = array_values(array_filter(array_keys(self::keys($domain, 'en')), self::isUnused(...)));

        self::assertSame([], $unused, 'Remove the key from both languages, or add its runtime pattern to BUILT_AT_RUNTIME.');
    }

    /**
     * A key the code translates as written: `trans('…')`, `'…'|trans`, `translate('…')`, and a label key a `match` arm
     * or an array of choices gives (`=> '…'`).
     */
    public function testEveryKeyTheCodeTranslatesExists(): void
    {
        preg_match_all('/(?:trans\(\s*|translate\(\s*|=>\s*)[\'"`](yiggle_hive\.[a-z0-9_.]*[a-z0-9_])[\'"`]|[\'"](yiggle_hive\.[a-z0-9_.]*[a-z0-9_])[\'"]\s*\|\s*trans\b/', self::code(), $matches);
        $translated = array_diff(array_unique(array_filter([...$matches[1], ...$matches[2]])), self::NOT_TRANSLATED);

        $missing = [];
        foreach (['en', 'nl'] as $locale) {
            $known = [...self::keys('admin', $locale), ...self::keys('yiggle_hive', $locale)];
            foreach ($translated as $key) {
                if (! \array_key_exists($key, $known)) {
                    $missing[] = $locale . ': ' . $key;
                }
            }
        }
        sort($missing);

        self::assertSame([], $missing, 'Add the key to translations, in English and Dutch.');
    }

    private static function isUnused(string $key): bool
    {
        foreach (self::BUILT_AT_RUNTIME as $pattern) {
            if (preg_match($pattern, $key) === 1) {
                return false;
            }
        }

        $code = self::code();
        if (str_contains($code, $key)) {
            return false;
        }

        // Most keys are written as a shared prefix constant or helper plus their last part.
        $parts = explode('.', $key);

        return preg_match('/\b' . preg_quote(end($parts), '/') . '\b/', $code) !== 1;
    }

    /**
     * @return array<string, mixed>
     */
    private static function keys(string $domain, string $locale): array
    {
        $translations = Yaml::parseFile(self::ROOT . '/translations/' . $domain . '.' . $locale . '.yaml');
        self::assertIsArray($translations);

        return self::flatten($translations);
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, mixed>
     */
    private static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];
        foreach ($tree as $name => $value) {
            $key = $prefix . $name;
            if (\is_array($value)) {
                $flat += self::flatten($value, $key . '.');
            } else {
                $flat[$key] = $value;
            }
        }

        return $flat;
    }

    private static function code(): string
    {
        if (self::$code === null) {
            $finder = new Finder()->files()->in(array_map(static fn (string $dir): string => self::ROOT . '/' . $dir, self::CODE))
                ->name(['*.php', '*.js', '*.twig', '*.xml', '*.yaml'])
                ->exclude('node_modules');
            $code = '';
            foreach ($finder as $file) {
                $code .= $file->getContents() . "\n";
            }
            self::$code = $code;
        }

        return self::$code;
    }
}
