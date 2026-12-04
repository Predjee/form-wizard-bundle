<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261208120000;

require_once __DIR__ . '/../../../migrations/Version20261208120000.php';

final class Version20261208120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_form_payment_settings (form_uuid VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement('CREATE TABLE fw_orders (id VARCHAR(36) PRIMARY KEY)');
        $this->connection->executeStatement("INSERT INTO fw_form_payment_settings (form_uuid) VALUES ('form')");
    }

    public function testExistingFormsSellToConsumersAtHomeAndTheColumnsAreDroppedAgain(): void
    {
        $this->migrate('up');

        self::assertSame(
            [
                'buyers' => 'consumers',
                'sales_region' => 'home_country',
            ],
            $this->connection->fetchAssociative('SELECT buyers, sales_region FROM fw_form_payment_settings'),
        );
        $orders = $this->connection->createSchemaManager()->introspectTable('fw_orders');
        foreach (['customer_country', 'customer_business', 'customer_company_name', 'customer_vat_number'] as $column) {
            self::assertTrue($orders->hasColumn($column), $column);
        }

        $this->migrate('down');

        $settings = $this->connection->createSchemaManager()->introspectTable('fw_form_payment_settings');
        self::assertFalse($settings->hasColumn('buyers'));
        self::assertFalse($this->connection->createSchemaManager()->introspectTable('fw_orders')->hasColumn('customer_country'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261208120000($this->connection, new NullLogger());
        $migration->{$direction}($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
