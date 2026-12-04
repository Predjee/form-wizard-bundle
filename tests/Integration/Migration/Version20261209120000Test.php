<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261209120000;

require_once __DIR__ . '/../../../migrations/Version20261209120000.php';

final class Version20261209120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_shop_settings (id INTEGER PRIMARY KEY)');
        $this->connection->executeStatement('CREATE TABLE fw_orders (id VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement('INSERT INTO fw_shop_settings (id) VALUES (1)');
        $this->connection->executeStatement("INSERT INTO fw_orders (id) VALUES ('order')");
    }

    public function testExistingShopsDoNotCheckAndExistingOrdersWereCheckedForFormatOnly(): void
    {
        $this->migrate('up');

        self::assertFalse((bool) $this->connection->fetchOne('SELECT check_vat_numbers FROM fw_shop_settings'));
        self::assertSame('format_only', $this->connection->fetchOne('SELECT customer_vat_number_check FROM fw_orders'));

        $this->migrate('down');

        self::assertFalse($this->connection->createSchemaManager()->introspectTable('fw_shop_settings')->hasColumn('check_vat_numbers'));
        self::assertFalse($this->connection->createSchemaManager()->introspectTable('fw_orders')->hasColumn('customer_vat_number_check'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261209120000($this->connection, new NullLogger());
        $migration->{$direction}($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
