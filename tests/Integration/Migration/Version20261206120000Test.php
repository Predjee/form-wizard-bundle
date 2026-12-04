<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261206120000;

require_once __DIR__ . '/../../../migrations/Version20261206120000.php';

/**
 * Order lines get a tax decision and price fields a tax category (FW-984).
 */
final class Version20261206120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, gross_cents INTEGER NOT NULL, tax_rate VARCHAR(10) DEFAULT NULL)');
        $this->connection->executeStatement('CREATE TABLE fw_fields (uuid VARCHAR(36) PRIMARY KEY, config CLOB NOT NULL)');
        foreach (['21', '9', '0', 'exempt', null] as $index => $rate) {
            $this->connection->insert('fw_order_lines', [
                'id' => $index + 1,
                'gross_cents' => 100,
                'tax_rate' => $rate,
            ]);
        }
        $this->connection->insert('fw_fields', [
            'uuid' => 'price',
            'config' => '{"vatRate":"21","price":12.5}',
        ]);
        $this->connection->insert('fw_fields', [
            'uuid' => 'group',
            'config' => '{"fields":[{"name":"meal","config":{"vatRate":"9"}},{"name":"gift","config":{"vatRate":"0"}}]}',
        ]);
        $this->connection->insert('fw_fields', [
            'uuid' => 'exempt',
            'config' => '{"vatRate":"exempt"}',
        ]);
    }

    public function testOrderLinesKeepTheirVatAsDutchDomesticDecisions(): void
    {
        $this->migrate();

        self::assertSame([
            ['standard', 2100, 'NL', 'domestic'],
            ['reduced', 900, 'NL', 'domestic'],
            ['zero', 0, 'NL', 'domestic'],
            ['exempt', 0, 'NL', 'exempt'],
            [null, null, null, null],
        ], array_map(
            static fn (array $row): array => [$row['tax_category'], $row['tax_rate_basis_points'] === null ? null : (int) $row['tax_rate_basis_points'], $row['tax_country'], $row['tax_scheme']],
            $this->connection->fetchAllAssociative('SELECT tax_category, tax_rate_basis_points, tax_country, tax_scheme FROM fw_order_lines ORDER BY id'),
        ));
        self::assertArrayNotHasKey('tax_rate', $this->connection->createSchemaManager()->introspectTableColumnsByUnquotedName('fw_order_lines'));
        self::assertTrue($this->connection->createSchemaManager()->tablesExist(['fw_tax_rates']));
    }

    public function testPriceFieldsGetCategoriesAlsoInsideAGroup(): void
    {
        $this->migrate();

        self::assertSame([
            'exempt' => '{"vatRate":"exempt"}',
            'group' => '{"fields":[{"name":"meal","config":{"vatRate":"reduced"}},{"name":"gift","config":{"vatRate":"zero"}}]}',
            'price' => '{"vatRate":"standard","price":12.5}',
        ], $this->connection->fetchAllKeyValue('SELECT uuid, config FROM fw_fields ORDER BY uuid'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate();

        $this->expectException(SkipMigration::class);
        $this->migrate();
    }

    private function migrate(): void
    {
        $migration = new Version20261206120000($this->connection, new NullLogger());
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
