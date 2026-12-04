<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Sulu gives no BC promise for its @internal types, so each one stays behind a single bundle class that is listed
 * under "Sulu internals we rely on" in docs/developer/architecture.md.
 */
final class SuluInternalsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private const array EXPECTED = [
        \Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider::class => 'src/Form/Infrastructure/Sulu/Metadata/FormSchema.php',
        \Sulu\Content\Application\ContentResolver\Value\ContentView::class => 'src/Form/Infrastructure/Sulu/Content/WizardSelectionPropertyResolver.php',
    ];

    public function testEachInternalSuluTypeIsUsedByOneListedClass(): void
    {
        self::assertSame(self::EXPECTED, self::internalSuluTypesInUse());
    }

    public function testTheArchitectureDocsListEveryInternalSuluType(): void
    {
        $docs = (string) file_get_contents(self::ROOT . '/docs/developer/architecture.md');
        $section = strstr($docs, '## Sulu internals we rely on');
        self::assertIsString($section, 'docs/developer/architecture.md has no "Sulu internals we rely on" section.');

        foreach (self::EXPECTED as $type => $file) {
            self::assertStringContainsString('`' . self::shortName($type) . '`', $section);
            self::assertStringContainsString('`' . self::shortName(basename($file, '.php')) . '`', $section);
        }
    }

    /**
     * @return array<string, string> internal Sulu type => the one file that uses it
     */
    private static function internalSuluTypesInUse(): array
    {
        $users = [];
        foreach (new Finder()->files()->in(self::ROOT . '/src')->name('*.php')->sortByName() as $file) {
            preg_match_all('/^use (Sulu\\\\[\w\\\\]+);$/m', $file->getContents(), $matches);
            foreach ($matches[1] as $type) {
                if (self::isInternal($type)) {
                    $users[$type][] = 'src/' . str_replace('\\', '/', $file->getRelativePathname());
                }
            }
        }

        ksort($users);
        foreach ($users as $type => $files) {
            self::assertCount(1, $files, \sprintf('%s is used in more than one class: %s', $type, implode(', ', $files)));
        }

        return array_map(static fn (array $files): string => $files[0], $users);
    }

    private static function isInternal(string $type): bool
    {
        if (! class_exists($type) && ! interface_exists($type) && ! trait_exists($type) && ! enum_exists($type)) {
            return false;
        }

        return (bool) preg_match('/@internal\b/', (string) new \ReflectionClass($type)->getDocComment());
    }

    private static function shortName(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }
}
