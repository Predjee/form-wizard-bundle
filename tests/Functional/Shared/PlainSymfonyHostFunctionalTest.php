<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\Hive\Shared\Application\Check\CheckStatus;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationsCheck;
use Yiggle\Hive\Tests\Kernel\IsolatedKernel;
use Yiggle\Hive\Tests\Kernel\PlainSymfonyTestKernel;

/**
 * A fresh install works with the old recipe, the new recipe or no recipe at all.
 */
final class PlainSymfonyHostFunctionalTest extends TestCase
{
    private const string MIGRATIONS_NAMESPACE = 'Yiggle\\FormWizardBundle\\Migrations';

    public function testWithoutSuluTheAdminLayerIsNotLoaded(): void
    {
        $handlers = IsolatedKernel::run(
            new PlainSymfonyTestKernel(),
            static fn (KernelInterface $kernel): mixed => $kernel->getContainer()->getParameter(PlainSymfonyTestKernel::SULU_BUS_HANDLERS),
        );

        self::assertSame([], $handlers);
    }

    public function testEnableSuluWithoutSuluNamesTheMissingBundle(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Sulu\\Bundle\\AdminBundle\\SuluAdminBundle is not registered');

        IsolatedKernel::run(new PlainSymfonyTestKernel([
            'enable_sulu' => true,
        ]), static fn (): null => null);
    }

    public function testTheBundleRegistersItsMigrations(): void
    {
        $directories = $this->migrationDirectories(new PlainSymfonyTestKernel());

        self::assertSame(realpath(\dirname(__DIR__, 3) . '/migrations'), realpath($directories[self::MIGRATIONS_NAMESPACE]));
    }

    public function testAHostMappingForTheNamespaceWins(): void
    {
        $directories = $this->migrationDirectories(new PlainSymfonyTestKernel(migrationsConfig: [
            'migrations_paths' => [
                self::MIGRATIONS_NAMESPACE => '/host/migrations',
                'App\\Migrations' => '/host/app-migrations',
            ],
        ]));

        self::assertSame('/host/migrations', $directories[self::MIGRATIONS_NAMESPACE]);
        self::assertSame('/host/app-migrations', $directories['App\\Migrations']);
    }

    public function testTheSetupCheckReportsMigrationsUnderTheOldAndTheNewNamespace(): void
    {
        [$result] = IsolatedKernel::run(new PlainSymfonyTestKernel(), static function (KernelInterface $kernel): array {
            $factory = $kernel->getContainer()->get(PlainSymfonyTestKernel::MIGRATIONS);
            self::assertInstanceOf(DependencyFactory::class, $factory);
            $factory->getMetadataStorage()->ensureInitialized();

            return new MigrationsCheck($factory)->check();
        });

        self::assertSame(CheckStatus::Error, $result->status);
        self::assertStringContainsString('Version20261125120000', $result->message);
        self::assertStringContainsString('Version20270101120000', $result->message);
    }

    public function testTheSetupCheckAcceptsTheBaselineThatSkippedItselfOnAnUpgradedDatabase(): void
    {
        [$result] = IsolatedKernel::run(new PlainSymfonyTestKernel(), static function (KernelInterface $kernel): array {
            $factory = $kernel->getContainer()->get(PlainSymfonyTestKernel::MIGRATIONS);
            self::assertInstanceOf(DependencyFactory::class, $factory);
            $storage = $factory->getMetadataStorage();
            $storage->ensureInitialized();
            foreach ($factory->getMigrationRepository()->getMigrations()->getItems() as $migration) {
                \assert($migration instanceof AvailableMigration);
                if (! str_ends_with((string) $migration->getVersion(), 'Version20260401000000')) {
                    $storage->complete(new ExecutionResult($migration->getVersion(), Direction::UP, new \DateTimeImmutable()));
                }
            }

            return new MigrationsCheck($factory)->check();
        });

        self::assertSame(CheckStatus::Ok, $result->status, $result->message);
    }

    /**
     * @return array<string, string>
     */
    private function migrationDirectories(KernelInterface $kernel): array
    {
        return IsolatedKernel::run($kernel, static function (KernelInterface $kernel): array {
            $factory = $kernel->getContainer()->get(PlainSymfonyTestKernel::MIGRATIONS);
            self::assertInstanceOf(DependencyFactory::class, $factory);

            return $factory->getConfiguration()->getMigrationDirectories();
        });
    }
}
