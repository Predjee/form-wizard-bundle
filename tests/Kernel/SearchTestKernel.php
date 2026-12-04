<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use CmsIg\Seal\Integration\Symfony\SealBundle;
use Sulu\Search\Infrastructure\Symfony\HttpKernel\SuluSearchBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Sulu's search bundle on SEAL's in-memory adapter, for the forms in the admin search.
 */
final class SearchTestKernel extends MinimalTestKernel
{
    /**
     * Sulu's search admin and controllers need the full Sulu admin, which the test kernel does not load.
     */
    private const array SULU_ADMIN_SERVICES = [
        'sulu_search.search_admin',
        'sulu_search.admin_search_controller',
        'sulu_search.controller.website_search',
    ];

    #[\Override]
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new SealBundle();
        yield new SuluSearchBundle();
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_search';
    }

    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RemoveServicesPass(self::SULU_ADMIN_SERVICES), PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension('cmsig_seal', [
            'engines' => [
                'default' => [
                    'adapter' => 'memory://',
                ],
            ],
        ]);

        $loader->load(dirname(__DIR__) . '/config/services_test_search.php');
    }
}
