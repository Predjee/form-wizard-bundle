<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261211120000;

require_once __DIR__ . '/../../../migrations/Version20261211120000.php';

final class Version20261211120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_orders (id VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement('CREATE TABLE fw_submission_payment (id VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement("INSERT INTO fw_orders (id) VALUES ('order')");
    }

    public function testExistingOrdersHaveNoRefundAndTheTableIsDroppedAgain(): void
    {
        $this->migrate('up');

        self::assertNull($this->connection->fetchOne('SELECT refunded_at FROM fw_orders'));
        $schemaManager = $this->connection->createSchemaManager();
        self::assertTrue($schemaManager->tablesExist(['fw_refunds']));

        $this->migrate('down');

        self::assertFalse($schemaManager->tablesExist(['fw_refunds']));
        self::assertFalse($schemaManager->introspectTable('fw_orders')->hasColumn('refunded_at'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261211120000($this->connection, new NullLogger());
        $schema = $this->connection->createSchemaManager()->introspectSchema();
        $migration->{$direction}($schema);
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
