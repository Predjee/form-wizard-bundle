<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261212120000;

require_once __DIR__ . '/../../../migrations/Version20261212120000.php';

final class Version20261212120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_submission (uuid VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement('CREATE TABLE fw_refunds (id VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement("INSERT INTO fw_refunds (id) VALUES ('refund')");
    }

    public function testExistingRefundsKeepTheirPlacesAndTheTableIsDroppedAgain(): void
    {
        $this->migrate('up');

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT releases_places FROM fw_refunds'));
        $schemaManager = $this->connection->createSchemaManager();
        self::assertTrue($schemaManager->tablesExist(['fw_reservations']));

        $this->migrate('down');

        self::assertFalse($schemaManager->tablesExist(['fw_reservations']));
        self::assertFalse($schemaManager->introspectTable('fw_refunds')->hasColumn('releases_places'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261212120000($this->connection, new NullLogger());
        $schema = $this->connection->createSchemaManager()->introspectSchema();
        $migration->{$direction}($schema);
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
