<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;

/**
 * The docs describe the code as it is: every bundle type and method they name exists. CHANGELOG and UPGRADE.md are
 * left out, because they name what a release removed.
 */
final class DocNamesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const string NAMESPACE = 'Yiggle\\Hive\\';

    private const array DOCS = ['README.md', 'docs/user/*.md', 'docs/developer/*.md', 'docs/developer/extending/*.md'];

    /**
     * Pages that compare with what came before on purpose.
     */
    private const array HISTORY = ['docs/developer/builder-parity.md'];

    public function testEveryNamedBundleTypeAndMethodExists(): void
    {
        $missing = [];
        foreach (self::docs() as $path) {
            $text = (string) preg_replace('/```(?!php).*?```/s', '', (string) file_get_contents(self::ROOT . '/' . $path));
            preg_match_all('/`\\\\?(?:Yiggle\\\\Hive\\\\)?([A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)+|[A-Z][A-Za-z0-9]*(?=::))(?:::(\w+)(\(\))?)?/', $text, $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                $class = $this->resolve($match[1]);
                if ($class === null) {
                    if (str_contains($match[1], '\\') && str_starts_with($this->rootOf($match[1]), 'Hive')) {
                        $missing[] = sprintf('%s names %s', $path, $match[1]);
                    }

                    continue;
                }
                $member = $match[2] ?? '';
                if ($member !== '' && ! $this->hasMember($class, $member, ($match[3] ?? '') !== '')) {
                    $missing[] = sprintf('%s names %s::%s', $path, $match[1], $member);
                }
            }
        }

        self::assertSame([], array_values(array_unique($missing)), 'Docs name bundle types or methods that do not exist.');
    }

    /**
     * @return list<string>
     */
    private static function docs(): array
    {
        $paths = [];
        foreach (self::DOCS as $pattern) {
            foreach (glob(self::ROOT . '/' . $pattern) ?: [] as $file) {
                $path = substr($file, \strlen(self::ROOT) + 1);
                if (! \in_array($path, self::HISTORY, true)) {
                    $paths[] = $path;
                }
            }
        }

        return $paths;
    }

    /**
     * A namespaced name relative to the bundle, or a short name of a bundle type; null for anything else.
     *
     * @return class-string|null
     */
    private function resolve(string $name): ?string
    {
        if (str_contains($name, '\\')) {
            $class = self::NAMESPACE . $name;

            return $this->exists($class) ? $class : null;
        }

        return self::shortNames()[$name] ?? null;
    }

    private function rootOf(string $name): string
    {
        $first = strstr($name, '\\', true);

        return \in_array($first, ['Shared', 'Form', 'Submission', 'Upload', 'Notification', 'Processing', 'Pricing', 'Discount', 'Tax', 'Payment', 'Ordering'], true) ? 'Hive' : 'Other';
    }

    /**
     * @phpstan-assert-if-true class-string $class
     */
    private function exists(string $class): bool
    {
        return class_exists($class) || interface_exists($class) || enum_exists($class) || trait_exists($class);
    }

    /**
     * @param class-string $class
     */
    private function hasMember(string $class, string $member, bool $called): bool
    {
        if ($member === 'class') {
            return true;
        }
        $reflection = new \ReflectionClass($class);
        if ($called) {
            return $reflection->hasMethod($member);
        }

        return $reflection->hasConstant($member) || $reflection->hasMethod($member) || $reflection->hasProperty($member);
    }

    /**
     * Short names of the bundle's types that are unique.
     *
     * @return array<string, class-string>
     */
    private static function shortNames(): array
    {
        static $names = null;
        if ($names !== null) {
            return $names;
        }

        $byShort = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src'));
        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen(self::ROOT . '/src/'), -4);
            $byShort[$file->getBasename('.php')][] = self::NAMESPACE . str_replace('/', '\\', $relative);
        }

        $names = [];
        foreach ($byShort as $short => $classes) {
            if (\count($classes) === 1 && (class_exists($classes[0]) || interface_exists($classes[0]) || enum_exists($classes[0]) || trait_exists($classes[0]))) {
                $names[$short] = $classes[0];
            }
        }

        return $names;
    }
}
