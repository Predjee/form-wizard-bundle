<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261210120000;

require_once __DIR__ . '/../../../migrations/Version20261210120000.php';

final class Version20261210120000Test extends TestCase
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

    public function testExistingFormsSendNoInvoiceAndTheTablesAreDroppedAgain(): void
    {
        $this->migrate('up');

        self::assertSame('off', $this->connection->fetchOne('SELECT invoice_mode FROM fw_form_payment_settings'));
        $schemaManager = $this->connection->createSchemaManager();
        self::assertTrue($schemaManager->tablesExist(['fw_invoices', 'fw_invoice_sequences']));

        $this->migrate('down');

        self::assertFalse($schemaManager->tablesExist(['fw_invoices']));
        self::assertFalse($schemaManager->tablesExist(['fw_invoice_sequences']));
        self::assertFalse($schemaManager->introspectTable('fw_form_payment_settings')->hasColumn('invoice_mode'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261210120000($this->connection, new NullLogger());
        $schema = $this->connection->createSchemaManager()->introspectSchema();
        $migration->{$direction}($schema);
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
