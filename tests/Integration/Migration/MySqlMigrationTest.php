<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\FormWizardBundle\Tests\Kernel\IsolatedKernel;
use Yiggle\FormWizardBundle\Tests\Kernel\MinimalTestKernel;
use Yiggle\FormWizardBundle\Tests\Support\Migration\MigrationDatabase;

/**
 * Bundle migrations on a real MySQL or MariaDB server (FW-802, FW-920): an empty database and the databases of the
 * released versions 0.4.2 and 0.5.0 all end on exactly the schema of the ORM mapping, the check
 * `doctrine:schema:validate` does, without losing a row.
 *
 * Runs only when FW_TEST_MYSQL_URL points to a database whose name ends in "_test"; every table in it is dropped.
 */
final class MySqlMigrationTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $connection = MigrationDatabase::connect();
        if ($connection === null) {
            self::markTestSkipped('Set FW_TEST_MYSQL_URL to run the MySQL migration tests.');
        }
        $this->connection = $connection;
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testFreshInstallMatchesTheOrmMapping(): void
    {
        self::assertTrue(MigrationDatabase::baseline($this->connection));
        MigrationDatabase::upgrade($this->connection);

        self::assertSame([], $this->schemaDiff());
    }

    public function testV042DatabaseIsUpgradedToTheOrmMapping(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V042);

        self::assertFalse(MigrationDatabase::baseline($this->connection), 'The baseline must skip a database that already has the bundle tables.');
        MigrationDatabase::upgrade($this->connection);

        self::assertSame([], $this->schemaDiff());
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'awaiting_payment',
            'failed' => 'awaiting_payment',
            'free' => 'completed',
            'open' => 'awaiting_payment',
            'pending-free' => 'submitted',
            'refunded' => 'completed',
        ], $this->keyValue('SELECT uuid, status FROM fw_submission ORDER BY uuid'));
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'expired',
            'failed' => 'failed',
            'open' => 'open',
            'refunded' => 'refunded',
        ], $this->keyValue('SELECT submission_uuid, status FROM fw_submission_payment ORDER BY submission_uuid'));
        self::assertEquals([
            'form_uuid' => 'form',
            'payment_mode' => 'fixed',
            'payment_provider' => 'mollie',
            'currency' => 'EUR',
            'fixed_amount' => '12.50',
            'discount_codes_enabled' => 0,
            'show_receipt' => 1,
        ], $this->connection->fetchAssociative('SELECT form_uuid, payment_mode, payment_provider, currency, fixed_amount, discount_codes_enabled, show_receipt FROM fw_form_payment_settings'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM fw_step_fields WHERE step_uuid = 'step' AND field_uuid = 'field'"));
    }

    public function testV050DatabaseIsUpgradedWithoutChangingAnyRow(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V050);
        $tables = MigrationDatabase::bundleTables($this->connection);
        $before = MigrationDatabase::rows($this->connection, [...$tables, 're_references']);

        self::assertFalse(MigrationDatabase::baseline($this->connection), 'The baseline must skip a database that already has the bundle tables.');
        MigrationDatabase::upgrade($this->connection);
        MigrationDatabase::upgrade($this->connection);

        self::assertSame([], $this->schemaDiff());
        $added = ['fw_discount_code_series', 'fw_invoice_sequences', 'fw_invoices', 'fw_order_lines', 'fw_orders', 'fw_refunds', 'fw_reservations', 'fw_shop_settings', 'fw_tax_rates'];
        $after = MigrationDatabase::bundleTables($this->connection);
        sort($added);
        self::assertSame($tables, array_values(array_diff($after, $added)));
        self::assertSame($added, array_values(array_intersect($after, $added)));
        $after = MigrationDatabase::rows($this->connection, [...$tables, 're_references']);
        $after['fw_sent_notifications'] = $this->withoutAdminMailEntries($after['fw_sent_notifications']);
        $after = $this->withoutColumns($after, [
            'fw_discount_codes' => ['series_uuid', 'held_by', 'held_until', 'used_by'],
        ]);
        self::assertSame($before, $this->withoutDefaults($after, [
            'fw_forms' => [
                'kind' => 'form',
            ],
            'fw_steps' => [
                'kind_step' => null,
            ],
            'fw_form_payment_settings' => [
                'buyers' => 'consumers',
                'sales_region' => 'home_country',
                'invoice_mode' => 'off',
            ],
        ]));
        self::assertSame(Version20261202120000Test::expectedGrants(), Version20261202120000Test::grants($this->connection));
    }

    public function testRolesKeepAccessAfterThePermissionsPerTask(): void
    {
        Version20261202120000Test::createPermissionsTable($this->connection);
        Version20261202120000Test::seedRoles($this->connection);

        Version20261202120000Test::migrate($this->connection);
        Version20261202120000Test::migrate($this->connection);

        self::assertSame(Version20261202120000Test::expectedGrants(), Version20261202120000Test::grants($this->connection));
    }

    /**
     * Checks that every logged confirmation got an admin mail entry and that every entry is claimed at its send time
     * (FW-961), then returns the entries as they were before.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withoutAdminMailEntries(array $rows): array
    {
        $kept = [];
        $admin = [];
        $confirmed = [];
        foreach ($rows as $row) {
            self::assertSame($row['sent_at'], $row['claimed_at']);
            unset($row['claimed_at']);
            $key = $row['submission_uuid'] . ' ' . $row['sent_at'];
            if ($row['type'] === 'admin_notification') {
                $admin[] = $key;
                continue;
            }
            if ($row['type'] === 'confirmation') {
                $confirmed[] = $key;
            }
            $kept[] = $row;
        }

        sort($admin);
        sort($confirmed);
        self::assertSame($confirmed, $admin);
        usort($kept, static fn (array $a, array $b): int => serialize($a) <=> serialize($b));

        return $kept;
    }

    /**
     * Drops the columns later migrations added (FW-957), all empty on an upgraded database, so the rows can be compared.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @param array<string, list<string>> $columns
     * @return array<string, list<array<string, mixed>>>
     */
    private function withoutColumns(array $rows, array $columns): array
    {
        foreach ($columns as $table => $names) {
            foreach ($rows[$table] ?? [] as $index => $row) {
                foreach ($names as $name) {
                    self::assertNull($row[$name] ?? null);
                    unset($row[$name]);
                }
                $rows[$table][$index] = $row;
            }
        }

        return $rows;
    }

    /**
     * Checks that existing rows got the default of every added column, then returns the rows as they were before.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @param array<string, array<string, scalar|null>> $defaults
     * @return array<string, list<array<string, mixed>>>
     */
    private function withoutDefaults(array $rows, array $defaults): array
    {
        foreach ($defaults as $table => $columns) {
            foreach ($rows[$table] ?? [] as $index => $row) {
                foreach ($columns as $name => $default) {
                    self::assertSame($default, $row[$name] ?? null, $table . '.' . $name);
                    unset($row[$name]);
                }
                $rows[$table][$index] = $row;
            }
        }

        return $rows;
    }

    /**
     * SQL that would bring the fw_ tables in line with the ORM mapping; empty when they match. Host tables are ignored.
     *
     * @return list<string>
     */
    private function schemaDiff(): array
    {
        $target = IsolatedKernel::run(new MinimalTestKernel('test', false), function (KernelInterface $kernel): Schema {
            $em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            $events = $em->getEventManager();
            self::assertInstanceOf(EventManager::class, $events);
            $mysql = new EntityManager($this->connection, $em->getConfiguration(), $events);

            return new SchemaTool($mysql)->getSchemaFromMetadata($mysql->getMetadataFactory()->getAllMetadata());
        });

        $schemaManager = $this->connection->createSchemaManager();
        $current = $schemaManager->introspectSchema();
        foreach ([$target, $current] as $schema) {
            foreach ($schema->getTables() as $table) {
                $name = $table->getObjectName()->toString();
                if (! str_starts_with($name, 'fw_')) {
                    $schema->dropTable($name);
                }
            }
        }

        $diff = $schemaManager->createComparator()->compareSchemas($current, $target);

        return $this->connection->getDatabasePlatform()->getAlterSchemaSQL($diff);
    }

    /**
     * @return array<string, string>
     */
    private function keyValue(string $sql): array
    {
        /** @var array<string, string> */
        return $this->connection->fetchAllKeyValue($sql);
    }
}
