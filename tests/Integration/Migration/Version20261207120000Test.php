<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261207120000;

require_once __DIR__ . '/../../../migrations/Version20261207120000.php';

final class Version20261207120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_tax_rates (id INTEGER PRIMARY KEY AUTOINCREMENT)');
    }

    public function testTheShopSettingsTableIsCreatedAndDroppedAgain(): void
    {
        $this->migrate('up');

        $table = $this->connection->createSchemaManager()->introspectSchema()->getTable('fw_shop_settings');
        foreach (['country', 'iban', 'charges_vat', 'invoice_number_digits'] as $column) {
            self::assertTrue($table->hasColumn($column), $column);
        }

        $this->migrate('down');

        self::assertFalse($this->connection->createSchemaManager()->tablesExist(['fw_shop_settings']));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261207120000($this->connection, new NullLogger());
        $migration->{$direction}($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
