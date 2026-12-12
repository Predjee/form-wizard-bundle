<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;

/**
 * Keeps the public API boundary honest: every type is either `@api` or `@internal`, an `@api` type exposes only
 * `@api` bundle types (parents, interfaces, signatures, also in PHPDoc), only `@use-only` interfaces may gain methods
 * in a minor release, and the host-facing docs name only `@api` types.
 */
final class PublicApiTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../../src';

    private const string ROOT = __DIR__ . '/../../..';

    private const string NAMESPACE = 'Yiggle\\Hive\\';

    /**
     * Pages a host developer copies from. docs/developer/architecture.md is for contributors and names internals.
     * UPGRADE.md's class reference maps v0.4.2 names, internal ones included, and is checked only up to that heading.
     *
     * @var array<string, string|null> glob pattern => heading where checking stops
     */
    /**
     * Contexts whose contract may still change at any release.
     */
    private const array EXPERIMENTAL_CONTEXTS = ['Pricing', 'Discount', 'Tax', 'Payment', 'Ordering'];

    private const array HOST_DOCS = [
        'docs/developer/extending/*.md' => null,
        'docs/developer/reference.md' => null,
        'docs/developer/testing.md' => null,
        'docs/developer/getting-started.md' => null,
        'UPGRADE.md' => '## 0.4 to 0.5: reference',
    ];

    /**
     * Types that cannot carry a marker, with the reason.
     *
     * @var array<string, string>
     */
    private const array UNMARKED = [
        // Used from migrations/, outside the autoloaded source: an @internal tag makes IDEs flag every migration.
        \Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationSchema::class => 'migrations',
    ];

    /**
     * @var array<class-string, bool>|null
     */
    private static ?array $api = null;

    public function testEveryTypeIsEitherApiOrInternal(): void
    {
        $unmarked = [];
        $both = [];
        foreach (self::types() as $class => $reflection) {
            $doc = (string) $reflection->getDocComment();
            $isApi = self::hasTag($doc, 'api');
            $isInternal = self::hasTag($doc, 'internal');
            if (! $isApi && ! $isInternal && ! isset(self::UNMARKED[$class])) {
                $unmarked[] = $class;
            }
            if ($isApi && $isInternal) {
                $both[] = $class;
            }
        }

        self::assertSame([], $unmarked, 'Mark these types @api or @internal.');
        self::assertSame([], $both, 'These types are marked both @api and @internal.');
    }

    public function testUseOnlyMarksApiInterfaces(): void
    {
        $misplaced = [];
        foreach (self::types() as $class => $reflection) {
            if (self::hasTag((string) $reflection->getDocComment(), 'use-only')
                && (! $reflection->isInterface() || ! self::isApi($class))) {
                $misplaced[] = $class;
            }
        }

        self::assertSame([], $misplaced, 'Only @api interfaces can be @use-only.');
    }

    /**
     * A @use-only interface may gain methods in a minor release; the BC check must know exactly these.
     */
    public function testBcBaselineAllowsAddedMethodsOnlyOnUseOnlyInterfaces(): void
    {
        $useOnly = array_keys(array_filter(
            self::types(),
            static fn (\ReflectionClass $r): bool => self::hasTag((string) $r->getDocComment(), 'use-only'),
        ));

        $baseline = (string) file_get_contents(self::ROOT . '/.roave-backward-compatibility-check.xml');
        preg_match_all('/was added to interface ([^<$]+)\$#<\/ignored-regex>/', $baseline, $matches);
        $allowed = array_map(stripslashes(...), $matches[1]);
        sort($allowed);

        self::assertNotSame([], $useOnly);
        self::assertSame($useOnly, $allowed, 'Add one "was added to interface" regex per @use-only interface.');
    }

    public function testApiTypesExposeOnlyApiTypes(): void
    {
        $resolver = TypeResolver::create();
        $leaks = [];
        foreach (self::apiTypes() as $reflection) {
            foreach (self::exposedTypes($reflection, $resolver) as $where => $types) {
                foreach ($types as $type) {
                    if (! self::isApi($type)) {
                        $leaks[] = sprintf('%s: %s is @internal', $where, $type);
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($leaks)), 'An @api type must not expose @internal types.');
    }

    public function testStableApiTypesExposeNoExperimentalTypes(): void
    {
        $resolver = TypeResolver::create();
        $leaks = [];
        foreach (self::apiTypes() as $class => $reflection) {
            if (self::isExperimental($class)) {
                continue;
            }
            foreach (self::exposedTypes($reflection, $resolver) as $where => $types) {
                foreach ($types as $type) {
                    if (self::isExperimental($type)) {
                        $leaks[] = sprintf('%s: %s is @experimental', $where, $type);
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($leaks)), 'A stable @api type must not expose @experimental types.');
    }

    public function testApiTypesOfExperimentalContextsAreMarkedExperimental(): void
    {
        $unmarked = [];
        $misplaced = [];
        foreach (self::apiTypes() as $class => $reflection) {
            $marked = self::hasTag((string) $reflection->getDocComment(), 'experimental');
            $inExperimentalContext = \in_array(explode('\\', substr($class, \strlen(self::NAMESPACE)))[0], self::EXPERIMENTAL_CONTEXTS, true);
            if ($inExperimentalContext && ! $marked) {
                $unmarked[] = $class;
            }
            if (! $inExperimentalContext && $marked) {
                $misplaced[] = $class;
            }
        }

        self::assertSame([], $unmarked, 'Mark the @api types of an experimental context @experimental.');
        self::assertSame([], $misplaced, 'Only the types of an experimental context are @experimental.');
    }

    /**
     * Released migrations keep their namespace, so their rows in doctrine_migration_versions keep matching.
     */
    public function testNoNameFromBeforeYiggleHiveIsLeft(): void
    {
        $files = new Finder()->files()->in([self::ROOT . '/src', self::ROOT . '/config', self::ROOT . '/templates'])
            // Generated by the Symfony kernel in the test app.
            ->notPath('reference.php');

        $offending = [];
        foreach ($files as $file) {
            if (preg_match('/Yiggle\\\\+FormWizardBundle\\\\++(?!Migrations)|YiggleFormWizardBundle|yiggle_form_wizard|form-wizard-bundle|:form-wizard/', $file->getContents()) === 1) {
                $offending[] = substr($file->getRealPath(), \strlen((string) realpath(self::ROOT)) + 1);
            }
        }

        self::assertSame([], $offending);
    }

    public function testHostDocsNameOnlyApiTypes(): void
    {
        $shortNames = [];
        foreach (array_keys(self::types()) as $class) {
            $shortNames[substr($class, (int) strrpos($class, '\\') + 1)][] = $class;
        }

        $internal = [];
        $paths = [];
        foreach (self::HOST_DOCS as $pattern => $stopAt) {
            $files = glob(self::ROOT . '/' . $pattern) ?: [];
            self::assertNotSame([], $files, sprintf('No host docs match %s.', $pattern));
            foreach ($files as $file) {
                $paths[substr($file, \strlen(self::ROOT) + 1)] = $stopAt;
            }
        }

        foreach ($paths as $path => $stopAt) {
            $text = (string) file_get_contents(self::ROOT . '/' . $path);
            if ($stopAt !== null && str_contains($text, $stopAt)) {
                $text = strstr($text, $stopAt, true);
            }

            preg_match_all('/`\\\\?(?:Yiggle\\\\Hive\\\\)?([A-Z][A-Za-z0-9\\\\]*)(?:::\w+)?(?:\([^`]*\))?`/', (string) $text, $matches);
            foreach (array_unique($matches[1]) as $name) {
                $candidates = str_contains($name, '\\')
                    ? array_filter([self::NAMESPACE . $name], static fn (string $c): bool => isset(self::types()[$c]))
                    : $shortNames[$name] ?? [];
                foreach ($candidates as $class) {
                    if (! self::isApi($class)) {
                        $internal[] = sprintf('%s names %s', $path, $class);
                    }
                }
            }
        }

        self::assertSame([], $internal, 'Host docs must name only @api types.');
    }

    /**
     * @param \ReflectionClass<object> $class
     *
     * @return iterable<string, list<string>> location => bundle types it exposes
     */
    private static function exposedTypes(\ReflectionClass $class, TypeResolverInterface $resolver): iterable
    {
        $name = $class->getName();
        $parent = $class->getParentClass();
        // An @internal port may be implemented when the class marks every method of it @internal as well.
        $interfaces = array_filter(
            $class->getInterfaceNames(),
            static fn (string $interface): bool => self::isApi($interface) || ! self::isInternalPort($class, $interface),
        );
        yield $name . ' (extends/implements)' => self::bundleTypes([
            ...($parent !== false ? [$parent->getName()] : []),
            ...$interfaces,
            ...$class->getTraitNames(),
        ]);

        // Protected members matter only where a host may extend the class.
        $visible = \ReflectionMethod::IS_PUBLIC | ($class->isFinal() ? 0 : \ReflectionMethod::IS_PROTECTED);

        foreach ($class->getMethods($visible) as $method) {
            if (! self::isOwnMember($method->getDeclaringClass(), $method->getDocComment())) {
                continue;
            }

            $types = [self::resolve($resolver, $method, $method->getReturnType())];
            foreach ($method->getParameters() as $parameter) {
                $types[] = self::resolve($resolver, $parameter, $parameter->getType());
            }
            yield $name . '::' . $method->getName() . '()' => self::bundleTypes($types);
        }

        $constructor = $class->getConstructor();
        $internalConstructor = $constructor !== null && self::hasTag((string) $constructor->getDocComment(), 'internal');

        foreach ($class->getProperties($visible) as $property) {
            if (! self::isOwnMember($property->getDeclaringClass(), $property->getDocComment())
                || ($property->isPromoted() && $internalConstructor)) {
                continue;
            }

            yield $name . '::$' . $property->getName() => self::bundleTypes([
                self::resolve($resolver, $property, $property->getType()),
            ]);
        }
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    private static function isInternalPort(\ReflectionClass $class, string $interface): bool
    {
        $types = self::types();
        if (! isset($types[$interface])) {
            return false;
        }

        foreach ($types[$interface]->getMethods() as $method) {
            if (! self::hasTag((string) $class->getMethod($method->getName())->getDocComment(), 'internal')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param \ReflectionClass<object> $declaringClass
     */
    private static function isOwnMember(\ReflectionClass $declaringClass, string|false $doc): bool
    {
        return str_starts_with($declaringClass->getName(), self::NAMESPACE)
            && ! self::hasTag((string) $doc, 'internal');
    }

    /**
     * Resolves the PHPDoc type when there is one (generics, shapes, class-string<T>) and falls back to the native type.
     */
    private static function resolve(
        TypeResolverInterface $resolver,
        \ReflectionFunctionAbstract|\ReflectionParameter|\ReflectionProperty $subject,
        ?\ReflectionType $native,
    ): string {
        try {
            return (string) $resolver->resolve($subject);
        } catch (\Throwable) {
            return (string) $native;
        }
    }

    /**
     * @param list<string> $types
     *
     * @return list<string>
     */
    private static function bundleTypes(array $types): array
    {
        preg_match_all('/Yiggle\\\\Hive\\\\[A-Za-z0-9_\\\\]+/', implode(' ', $types), $matches);

        return array_values(array_unique($matches[0]));
    }

    private static function isExperimental(string $class): bool
    {
        $type = self::types()[$class] ?? null;

        return $type !== null && self::hasTag((string) $type->getDocComment(), 'experimental');
    }

    private static function isApi(string $class): bool
    {
        self::types();

        return self::$api[$class] ?? false;
    }

    private static function hasTag(string $doc, string $tag): bool
    {
        return preg_match('/(?:\/\*\*|^\s*\*)\s*@' . $tag . '\b/m', $doc) === 1;
    }

    /**
     * @return array<class-string, \ReflectionClass<object>>
     */
    private static function apiTypes(): array
    {
        return array_filter(self::types(), static fn (\ReflectionClass $r): bool => self::isApi($r->getName()));
    }

    /**
     * @return array<class-string, \ReflectionClass<object>>
     */
    private static function types(): array
    {
        static $types = null;
        if ($types !== null) {
            return $types;
        }

        $types = [];
        self::$api = [];
        foreach (new Finder()->files()->in(self::SRC)->name('*.php') as $file) {
            $class = self::NAMESPACE . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) && ! interface_exists($class) && ! enum_exists($class) && ! trait_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->getName() !== $class) {
                continue; // a class_alias kept for backward compatibility
            }

            $types[$class] = $reflection;
            self::$api[$class] = self::hasTag((string) $reflection->getDocComment(), 'api');
        }
        ksort($types);

        return $types;
    }
}
