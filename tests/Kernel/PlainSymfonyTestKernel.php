<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * A host like a fresh symfony/skeleton: no Sulu bundles, no bundle-specific doctrine_migrations configuration.
 */
final class PlainSymfonyTestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const string SULU_BUS_HANDLERS = 'test.sulu_message_bus_handlers';

    public const string MIGRATIONS = 'test.migrations_dependency_factory';

    /**
     * @param array<string, mixed> $formWizardConfig
     * @param array<string, mixed> $migrationsConfig
     */
    public function __construct(
        private readonly array $formWizardConfig = [],
        private readonly array $migrationsConfig = [],
    ) {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new YiggleFormWizardBundle();
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/fw_bundle/cache/plain_' . md5(serialize([$this->formWizardConfig, $this->migrationsConfig]));
    }

    #[\Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/fw_bundle/logs_plain';
    }

    public function process(ContainerBuilder $container): void
    {
        $handlers = [];
        foreach ($container->findTaggedServiceIds('messenger.message_handler') as $id => $tags) {
            foreach ($tags as $tag) {
                if (($tag['bus'] ?? null) === 'sulu_message_bus') {
                    $handlers[] = $id;
                }
            }
        }

        $container->setParameter(self::SULU_BUS_HANDLERS, $handlers);
        $container->setAlias(self::MIGRATIONS, 'doctrine.migrations.dependency_factory')->setPublic(true);
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'test',
            'test' => true,
            'mailer' => [
                'dsn' => 'null://null',
            ],
        ]);

        $container->loadFromExtension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            // doctrine-bundle 3 always uses native lazy objects; 2.13 on ORM 3.4+ needs them switched on.
            'orm' => version_compare(\Composer\InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0', '3.0.0', '<')
                && version_compare(\Composer\InstalledVersions::getVersion('doctrine/orm') ?? '0', '3.4.0', '>=') ? [
                    'enable_native_lazy_objects' => true,
                ] : [],
        ]);

        $container->loadFromExtension('doctrine_migrations', $this->migrationsConfig);

        $container->loadFromExtension('yiggle_form_wizard', [
            'uploads' => [
                'directory' => sys_get_temp_dir() . '/fw_bundle/uploads',
            ],
        ] + $this->formWizardConfig);
    }
}
