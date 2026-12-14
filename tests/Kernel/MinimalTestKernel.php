<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Sulu\Messenger\Infrastructure\Symfony\HttpKernel\SuluMessengerBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Yiggle\Hive\YiggleHiveBundle;

class MinimalTestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        // The admin writes go over sulu_message_bus, as in a Sulu host.
        yield new SuluMessengerBundle();
        yield new YiggleHiveBundle();
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/hive_bundle/cache/' . $this->environment . '_minimal_v15' . ($this->commerceEnabled() ? '' : '_nocommerce') . ($this->invoicesEnabled() ? '' : '_noinvoices');
    }

    #[\Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/hive_bundle/logs_minimal' . ($this->commerceEnabled() ? '' : '_nocommerce') . ($this->invoicesEnabled() ? '' : '_noinvoices');
    }

    protected function commerceEnabled(): bool
    {
        return true;
    }

    protected function invoicesEnabled(): bool
    {
        return true;
    }

    protected function configurationKey(): string
    {
        return 'yiggle_hive';
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'test',
            'test' => true,
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
            'translator' => [
                'fallbacks' => ['en'],
            ],
            'router' => [
                'utf8' => true,
            ],
            'mailer' => [
                'dsn' => 'null://null',
            ],
            'lock' => 'flock',
            // Symfony 8.2 lowered 4xx logging to warning; pin it so the tests see the same log on every version.
            'exceptions' => [
                NotFoundHttpException::class => [
                    'log_level' => 'error',
                ],
                BadRequestHttpException::class => [
                    'log_level' => 'error',
                ],
                UnprocessableEntityHttpException::class => [
                    'log_level' => 'error',
                ],
            ],
        ]);

        $container->loadFromExtension('twig', [
            'default_path' => dirname(__DIR__) . '/Fixtures/templates',
        ]);

        $container->loadFromExtension($this->configurationKey(), [
            'enable_sulu' => false,
            'uploads' => [
                'directory' => sys_get_temp_dir() . '/hive_bundle/uploads',
            ],
            // Functional tests finish wizards instantly and many times from one IP; SpamGuard has its own unit tests.
            'spam_protection' => [
                'min_seconds' => 0,
                'max_completions' => 0,
                'max_previews' => 0,
            ],
            'commerce' => [
                'enabled' => $this->commerceEnabled(),
                'payment' => [
                    'fake' => [
                        'enabled' => true,
                    ],
                ],
                'tax_rate_check' => [
                    'enabled' => true,
                ],
                'invoices' => [
                    'enabled' => $this->invoicesEnabled(),
                ],
            ],
        ]);

        $container->loadFromExtension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                // doctrine-bundle 3 always uses native lazy objects and rejects both options;
                // doctrine-bundle 2.13 (the lowest supported) does not know enable_native_lazy_objects yet.
                ...(version_compare(\Composer\InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0', '3.0.0', '>=') ? [] : [
                    'auto_generate_proxy_classes' => true,
                    ...(version_compare(\Composer\InstalledVersions::getVersion('doctrine/orm') ?? '0', '3.4.0', '>=') ? [
                        'enable_native_lazy_objects' => true,
                    ] : []),
                ]),
                'mappings' => [
                    'YiggleHiveBundleForm' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => dirname(__DIR__, 2) . '/src/Form/Domain/Model',
                        'prefix' => 'Yiggle\Hive\Form\Domain\Model',
                    ],
                    'YiggleHiveBundleSubmission' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => dirname(__DIR__, 2) . '/src/Submission/Domain/Model',
                        'prefix' => 'Yiggle\Hive\Submission\Domain\Model',
                    ],
                    'YiggleHiveBundleNotification' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => dirname(__DIR__, 2) . '/src/Notification/Domain/Model',
                        'prefix' => 'Yiggle\Hive\Notification\Domain\Model',
                    ],
                ],
            ],
        ]);

        $loader->load(dirname(__DIR__) . '/config/services_test.php');
        if ($this->commerceEnabled()) {
            $loader->load(dirname(__DIR__) . '/config/services_test_commerce.php');
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(dirname(__DIR__) . '/config/routes.yaml');
        if ($this->commerceEnabled()) {
            $routes->import(dirname(__DIR__, 2) . '/src/Discount/UserInterface/Controller/Admin/DiscountAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Discount/UserInterface/Controller/Admin/DiscountCodeAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Discount/UserInterface/Controller/Admin/DiscountCodeSeriesAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Ordering/UserInterface/Controller/Admin/ShopSettingsAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Ordering/UserInterface/Controller/Admin/InvoiceAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Ordering/UserInterface/Controller/Admin/RefundAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Ordering/UserInterface/Controller/Admin/OfflinePaymentAdminController.php', 'attribute');
            $routes->import(dirname(__DIR__, 2) . '/src/Ordering/UserInterface/Controller/Admin/ExtraPaymentAdminController.php', 'attribute');
        }
    }
}
