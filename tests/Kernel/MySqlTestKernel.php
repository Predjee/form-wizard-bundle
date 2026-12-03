<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Kernel;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Tests\Support\Migration\MigrationDatabase;

/**
 * The minimal kernel on the MySQL or MariaDB database of FW_TEST_MYSQL_URL, for the upgrade tests (FW-920).
 */
final class MySqlTestKernel extends MinimalTestKernel
{
    #[\Override]
    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '_mysql';
    }

    #[\Override]
    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        parent::configureContainer($container, $loader);

        $container->loadFromExtension('doctrine', [
            'dbal' => [
                'url' => '%env(' . MigrationDatabase::ENV . ')%',
                // MySQL reports only rows an UPDATE changed by default; counting matched rows instead makes the
                // conditional updates (payment claim, discount hold) the only guard the concurrency tests can see.
                'options' => [
                    \Pdo\Mysql::ATTR_FOUND_ROWS => true,
                ],
            ],
        ]);
    }
}
