<?php

declare(strict_types=1);

/*
 * Runtime smoke test against the production autoloader (`composer dump-autoload --no-dev`).
 *
 * Tests always run with autoload-dev, so they cannot notice runtime code that depends on a dev-only
 * class (for example a `@phpstan-import-type` from a tools namespace that Symfony TypeInfo resolves
 * at runtime). This script therefore uses no class from tests/ or from a require-dev package: it
 * boots a minimal kernel, warms its caches, and resolves the TypeInfo of every #[MapRequestPayload]
 * DTO and every Messenger message, following nested bundle classes.
 *
 * Run it through `composer smoke-no-dev`, which dumps the autoloader without dev and restores it.
 */

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\WrappingTypeInterface;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

const BUNDLE_NAMESPACE = 'Yiggle\\FormWizardBundle\\';

if (class_exists(PHPUnit\Framework\TestCase::class)) {
    fwrite(STDERR, "The dev autoloader is active. Run `composer smoke-no-dev` instead.\n");
    exit(1);
}

final class NoDevSmokeKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const string TYPE_RESOLVER = 'no_dev_smoke.type_resolver';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new YiggleFormWizardBundle();
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return dirname(__DIR__, 2);
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/fw_bundle/no_dev_smoke/cache';
    }

    #[\Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/fw_bundle/no_dev_smoke/logs';
    }

    /**
     * Exposes the resolver the serializer uses at runtime (phpdoc aware, so it resolves type imports).
     */
    public function process(ContainerBuilder $container): void
    {
        $container->setAlias(self::TYPE_RESOLVER, 'type_info.resolver')->setPublic(true);
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'smoke',
            'mailer' => [
                'dsn' => 'null://null',
            ],
        ]);

        $container->loadFromExtension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            // doctrine-bundle 3 always uses native lazy objects and deprecates the option;
            // doctrine-bundle 2.13 (the lowest supported) does not know it yet, so only pass it on ORM 3.4+.
            'orm' => version_compare(Composer\InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0', '3.0.0', '<')
                && version_compare(Composer\InstalledVersions::getVersion('doctrine/orm') ?? '0', '3.4.0', '>=')
                ? [
                    'enable_native_lazy_objects' => true,
                ]
                : [],
        ]);

        $container->loadFromExtension('yiggle_form_wizard', [
            'enable_sulu' => false,
            'uploads' => [
                'directory' => sys_get_temp_dir() . '/fw_bundle/no_dev_smoke/uploads',
            ],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}

/**
 * Classes whose source mentions $needle, derived from the PSR-4 path below src/.
 *
 * @return list<class-string>
 */
function bundleClassesMentioning(string $srcDir, string $needle): array
{
    $classes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $file */
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php' || ! str_contains((string) file_get_contents($file->getPathname()), $needle)) {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($srcDir) + 1, -4);
        /** @var class-string $class */
        $class = BUNDLE_NAMESPACE . str_replace('/', '\\', $relative);
        $classes[] = $class;
    }

    sort($classes);

    return $classes;
}

/**
 * @param class-string $class
 *
 * @return list<class-string>
 */
function payloadClasses(string $class): array
{
    $payloads = [];
    foreach (new ReflectionClass($class)->getMethods() as $method) {
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($parameter->getAttributes(MapRequestPayload::class) !== [] && $type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                /** @var class-string $payload */
                $payload = $type->getName();
                $payloads[] = $payload;
            }
        }
    }

    return $payloads;
}

/**
 * @param class-string $handler
 *
 * @return list<class-string>
 */
function handledMessages(string $handler): array
{
    $reflection = new ReflectionClass($handler);
    $messages = [];
    foreach ($reflection->getAttributes(AsMessageHandler::class) as $attribute) {
        $method = $reflection->getMethod($attribute->newInstance()->method ?? '__invoke');
        $type = $method->getParameters()[0]?->getType();
        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            /** @var class-string $message */
            $message = $type->getName();
            $messages[] = $message;
        }
    }

    return $messages;
}

/**
 * Object classes anywhere inside $type, including collection, generic and array shape members.
 *
 * @return iterable<string>
 */
function referencedClasses(Type $type): iterable
{
    if ($type instanceof ObjectType) {
        yield $type->getClassName();
    }
    if ($type instanceof CompositeTypeInterface) {
        foreach ($type->getTypes() as $inner) {
            yield from referencedClasses($inner);
        }
    }
    if ($type instanceof CollectionType) {
        yield from referencedClasses($type->getCollectionKeyType());
        yield from referencedClasses($type->getCollectionValueType());
    }
    if ($type instanceof GenericType) {
        foreach ($type->getVariableTypes() as $inner) {
            yield from referencedClasses($inner);
        }
    }
    if ($type instanceof ArrayShapeType) {
        foreach ($type->getShape() as $element) {
            yield from referencedClasses($element['type']);
        }
    }
    if ($type instanceof WrappingTypeInterface) {
        yield from referencedClasses($type->getWrappedType());
    }
}

/**
 * Resolves every property and constructor parameter type of $class, then of the bundle classes they reference.
 *
 * @param array<string, true> $seen
 */
function resolveTypes(TypeResolverInterface $resolver, string $class, array &$seen): void
{
    if (isset($seen[$class]) || ! str_starts_with($class, BUNDLE_NAMESPACE)) {
        return;
    }
    $seen[$class] = true;

    if (! class_exists($class) && ! interface_exists($class)) {
        throw new RuntimeException(sprintf('Class %s is referenced by a resolved type but cannot be autoloaded.', $class));
    }

    $reflection = new ReflectionClass($class);
    $subjects = $reflection->getProperties();
    foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
        $subjects[] = $parameter;
    }

    foreach ($subjects as $subject) {
        try {
            $type = $resolver->resolve($subject);
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('TypeInfo cannot resolve %s::$%s: %s', $class, $subject->getName(), $e->getMessage()), 0, $e);
        }

        foreach (referencedClasses($type) as $referenced) {
            resolveTypes($resolver, $referenced, $seen);
        }
    }
}

$kernel = new NoDevSmokeKernel('prod', false);
$application = new Application($kernel);
$application->setAutoExit(false);
$application->setCatchExceptions(false);

$output = new ConsoleOutput();
$application->run(new ArrayInput([
    'command' => 'cache:clear',
    '--no-warmup' => true,
]), $output);
$application->run(new ArrayInput([
    'command' => 'cache:warmup',
]), $output);
$kernel->boot();

$srcDir = $root . '/src';
$roots = [];
foreach (bundleClassesMentioning($srcDir, 'MapRequestPayload') as $controller) {
    array_push($roots, ...payloadClasses($controller));
}
foreach (bundleClassesMentioning($srcDir, '#[AsMessageHandler') as $handler) {
    array_push($roots, ...handledMessages($handler));
}

if ($roots === []) {
    fwrite(STDERR, "No #[MapRequestPayload] DTOs or Messenger messages found; the smoke test would prove nothing.\n");
    exit(1);
}

$resolver = $kernel->getContainer()->get(NoDevSmokeKernel::TYPE_RESOLVER);
assert($resolver instanceof TypeResolverInterface);
$seen = [];
foreach (array_unique($roots) as $class) {
    resolveTypes($resolver, $class, $seen);
}

$output->writeln(sprintf('<info>OK</info> container warmed; TypeInfo resolved for %d bundle classes reachable from %d DTOs and messages.', count($seen), count(array_unique($roots))));
