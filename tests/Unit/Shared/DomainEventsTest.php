<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Keeps ADR 002 true: every event lives in `<Context>/Domain/Event`, is a final readonly value object named `*Event`
 * and is part of the public API.
 */
final class DomainEventsTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../../src';

    public function testNoEventDirectoryOutsideTheDomainLayer(): void
    {
        $misplaced = [];
        foreach ((new Finder())->directories()->in(self::SRC)->name('Event') as $directory) {
            if (! preg_match('#^[A-Za-z]+/Domain/Event$#', $directory->getRelativePathname())) {
                $misplaced[] = $directory->getRelativePathname();
            }
        }

        self::assertSame([], $misplaced, 'Events belong in <Context>/Domain/Event (ADR 002).');
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('events')]
    public function testEventIsAPublicFinalReadonlyValueObject(string $class): void
    {
        $reflection = new \ReflectionClass($class);

        self::assertStringEndsWith('Event', $reflection->getShortName());
        self::assertTrue($reflection->isFinal(), $class . ' must be final.');
        self::assertTrue($reflection->isReadOnly(), $class . ' must be readonly.');
        self::assertNull($reflection->getParentClass() ?: null, $class . ' must not extend a framework event.');
        self::assertStringContainsString('@api', (string) $reflection->getDocComment(), $class . ' must be @api.');
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function events(): iterable
    {
        $files = (new Finder())->files()->in(self::SRC)->path('#^[A-Za-z]+/Domain/Event/#')->name('*.php');
        foreach ($files as $file) {
            /** @var class-string $class */
            $class = 'Yiggle\\FormWizardBundle\\' . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            yield $file->getFilename() => [$class];
        }
    }
}
