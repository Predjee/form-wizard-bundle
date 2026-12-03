<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Doctrine\Migrations\DependencyFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\FormWizardBundle\Tests\Kernel\IsolatedKernel;
use Yiggle\FormWizardBundle\Tests\Kernel\PlainSymfonyTestKernel;

/**
 * A fresh install works with the old recipe, the new recipe or no recipe at all (FW-814).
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
