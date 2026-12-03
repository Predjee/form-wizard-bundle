<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Concurrency;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;
use Yiggle\FormWizardBundle\Tests\Support\Migration\MigrationDatabase;

/**
 * Two visitors at the same moment, in two processes on MySQL or MariaDB: the guards SQLite cannot prove (FW-957,
 * FW-967). Each test starts from the migrated schema. Runs only with FW_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
abstract class MySqlConcurrencyTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected Connection $connection;

    #[\Override]
    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set FW_TEST_MYSQL_URL to run the MySQL tests.');
        }

        self::bootKernel();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        MigrationDatabase::dropAllTables($this->connection);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection);
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MySqlTestKernel::class;
    }
}
