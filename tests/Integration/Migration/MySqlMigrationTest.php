<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\Hive\Migrations\Version20261215120000;
use Yiggle\Hive\Tests\Kernel\IsolatedKernel;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

/**
 * Bundle migrations on a real MySQL or MariaDB server: an empty database and the databases of the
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
        ], $this->keyValue('SELECT uuid, status FROM hive_submission ORDER BY uuid'));
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'expired',
            'failed' => 'failed',
            'open' => 'open',
            'refunded' => 'refunded',
        ], $this->keyValue('SELECT submission_uuid, status FROM hive_submission_payment ORDER BY submission_uuid'));
        self::assertEquals([
            'form_uuid' => 'form',
            'payment_mode' => 'online',
            'payment_provider' => 'mollie',
            'currency' => 'EUR',
            'fixed_amount' => '12.50',
            'discount_codes_enabled' => 0,
            'show_receipt' => 1,
        ], $this->connection->fetchAssociative('SELECT form_uuid, payment_mode, payment_provider, currency, fixed_amount, discount_codes_enabled, show_receipt FROM hive_form_payment_settings'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM hive_step_fields WHERE step_uuid = 'step' AND field_uuid = 'field'"));
    }

    public function testV050DatabaseIsUpgradedWithoutChangingAnyRow(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V050);
        $tables = MigrationDatabase::bundleTables($this->connection, 'fw_');
        $before = self::withoutEnabledFlag(self::withPaymentModesOf025(MigrationDatabase::rows($this->connection, $tables)));
        $grants = $this->keyValue("SELECT CONCAT(idRoles, ' ', context), permissions FROM se_permissions WHERE context LIKE 'yiggle.%'");
        $references = $this->keyValue('SELECT id, resourceKey FROM re_references');

        self::assertFalse(MigrationDatabase::baseline($this->connection), 'The baseline must skip a database that already has the bundle tables.');
        MigrationDatabase::upgrade($this->connection);
        MigrationDatabase::rerunLatest($this->connection);

        self::assertSame([], $this->schemaDiff());
        self::assertSame([], MigrationDatabase::bundleTables($this->connection, 'fw_'));
        $renamed = array_map(static fn (string $table): string => 'hive_' . substr($table, 3), $tables);
        $added = ['hive_discount_code_series', 'hive_form_definitions', 'hive_invoice_sequences', 'hive_invoices', 'hive_order_lines', 'hive_orders', 'hive_refunds', 'hive_reservations', 'hive_shop_settings', 'hive_tax_rate_findings', 'hive_tax_rates'];
        $expectedTables = [...$renamed, ...$added];
        sort($expectedTables);
        self::assertSame($expectedTables, MigrationDatabase::bundleTables($this->connection));

        $after = MigrationDatabase::rows($this->connection, $renamed);
        $after['hive_sent_notifications'] = $this->withoutAdminMailEntries($after['hive_sent_notifications']);
        self::assertFalse($this->connection->createSchemaManager()->introspectTableByUnquotedName('hive_forms')->hasColumn('enabled'));
        foreach ($after['hive_submission'] as $index => $submission) {
            self::assertIsString($submission['definition_hash'], 'Every submission keeps a definition.');
            unset($after['hive_submission'][$index]['definition_hash']);
        }
        $after = $this->withoutColumns($after, [
            'hive_discount_codes' => ['series_uuid', 'held_by', 'held_until', 'used_by'],
        ]);
        self::assertSame(array_combine($renamed, $before), $this->withoutDefaults($after, [
            'hive_forms' => [
                'kind' => 'form',
            ],
            'hive_steps' => [
                'kind_step' => null,
            ],
            'hive_form_payment_settings' => [
                'buyers' => 'consumers',
                'sales_region' => 'home_country',
                'invoice_mode' => 'off',
                'supply_kind' => 'admission',
            ],
        ]));

        $grantsAfter = $this->keyValue("SELECT CONCAT(idRoles, ' ', context), permissions FROM se_permissions WHERE context LIKE 'yiggle.%'");
        ksort($grantsAfter);
        self::assertSame($this->expectedGrants($grants), $grantsAfter);
        self::assertSame(array_map(static fn (string $key): string => str_replace('fw_forms', 'hive_forms', $key), $references), $this->keyValue('SELECT id, resourceKey FROM re_references'));
    }

    /**
     * A development database that ran the 0.6 migration before payment modes, supply kinds and the official rate check
     * still holds the old payment modes and lacks the new columns and table; running the migration again (UPGRADE.md)
     * adds only those.
     */
    public function testDatabaseOnAnEarlier06BuildOnlyGetsTheLaterSteps(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V050);
        $oldModes = $this->keyValue('SELECT form_uuid, payment_mode FROM fw_form_payment_settings ORDER BY form_uuid');
        $firstForm = array_key_first($oldModes);
        self::assertNotNull($firstForm, 'The 0.5.0 dump must hold payment settings.');
        $oldModes[$firstForm] = 'afterward';
        MigrationDatabase::upgrade($this->connection);
        foreach ($oldModes as $form => $mode) {
            $this->connection->update('hive_form_payment_settings', [
                'payment_mode' => $mode,
            ], [
                'form_uuid' => $form,
            ]);
        }
        foreach ([
            'hive_form_payment_settings' => 'supply_kind',
            'hive_order_lines' => 'supply_kind',
        ] as $table => $column) {
            $this->connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
        }
        // The build before the threshold question stored "below" for every shop.
        $this->connection->executeStatement('ALTER TABLE hive_shop_settings MODIFY above_eu_threshold TINYINT(1) DEFAULT 0 NOT NULL');
        $this->connection->executeStatement('ALTER TABLE hive_shop_settings DROP COLUMN vat_registrations_outside_eu');
        $this->connection->executeStatement('ALTER TABLE hive_shop_settings DROP COLUMN subdivision');
        // The build before neutral customers stored a VAT number, its VIES check, EU sales and a VAT number role.
        $this->connection->executeStatement("ALTER TABLE hive_orders DROP COLUMN customer_subdivision, DROP COLUMN customer_postal_code, CHANGE customer_tax_id customer_vat_number VARCHAR(20) DEFAULT NULL, CHANGE customer_tax_id_check customer_vat_number_check VARCHAR(20) DEFAULT 'format_only' NOT NULL");
        $firstSettings = $this->connection->fetchOne('SELECT form_uuid FROM hive_form_payment_settings ORDER BY form_uuid');
        $this->connection->update('hive_form_payment_settings', [
            'sales_region' => 'eu',
        ], [
            'form_uuid' => $firstSettings,
        ]);
        $firstField = $this->connection->fetchOne('SELECT uuid FROM hive_fields ORDER BY uuid');
        $priceField = $this->connection->fetchOne('SELECT uuid FROM hive_fields ORDER BY uuid DESC');
        $this->connection->update('hive_fields', [
            'config' => json_encode([
                'vatRate' => 'standard',
                'pricesExcludeVat' => true,
            ], \JSON_THROW_ON_ERROR),
        ], [
            'uuid' => $priceField,
        ]);
        $this->connection->update('hive_fields', [
            'config' => json_encode([
                'role' => 'vat_number',
            ], \JSON_THROW_ON_ERROR),
        ], [
            'uuid' => $firstField,
        ]);
        // The build before neutral tax names stored a rate in basis points, a country and EU schemes.
        $this->connection->executeStatement('ALTER TABLE hive_order_lines CHANGE tax_rate_ppm tax_rate_basis_points INT DEFAULT NULL, CHANGE tax_jurisdiction tax_country VARCHAR(2) DEFAULT NULL, DROP COLUMN tax_name');
        // The build before neutral seller names stored a VAT number and VAT status.
        $this->connection->executeStatement('ALTER TABLE hive_shop_settings CHANGE tax_number vat_number VARCHAR(20) DEFAULT NULL, CHANGE charges_tax charges_vat TINYINT(1) NOT NULL');
        $orderLines = $this->connection->fetchAllAssociative('SELECT id, tax_rate_basis_points, tax_country, tax_scheme FROM hive_order_lines ORDER BY id');
        $this->connection->insert('hive_shop_settings', [
            'id' => 1,
            'country' => 'NL',
            'payment_term_days' => 14,
            'charges_vat' => 1,
            'invoice_prefix' => '',
            'invoice_number_with_year' => 1,
            'invoice_number_digits' => 4,
            'updated_at' => '2026-12-01 10:00:00',
        ]);
        $this->connection->executeStatement('DROP TABLE hive_tax_rate_findings');
        // The build before own rates worldwide stored administrators' rates in basis points.
        $this->connection->executeStatement('ALTER TABLE hive_tax_rates CHANGE rate_ppm rate_basis_points INT NOT NULL');
        $this->connection->insert('hive_tax_rates', [
            'country' => 'NL',
            'category' => 'standard',
            'rate_basis_points' => 2150,
            'valid_from' => '2027-01-01',
            'created_at' => '2026-12-01 10:00:00',
        ]);
        $tables = MigrationDatabase::bundleTables($this->connection);
        $before = MigrationDatabase::rows($this->connection, $tables);

        MigrationDatabase::rerunLatest($this->connection);
        MigrationDatabase::rerunLatest($this->connection);

        $newModes = array_map(static fn (string $mode): string => $mode === 'none' ? 'offline' : 'online', $oldModes);
        self::assertSame($newModes, $this->keyValue('SELECT form_uuid, payment_mode FROM hive_form_payment_settings ORDER BY form_uuid'));
        self::assertContains('offline', $newModes);
        self::assertContains('online', $newModes);
        $after = MigrationDatabase::rows($this->connection, $tables);
        self::assertSame(['admission'], array_values(array_unique(array_column($after['hive_form_payment_settings'], 'supply_kind'))));
        self::assertSame([null], array_column($after['hive_shop_settings'], 'above_eu_threshold'), 'An unanswered threshold is asked again.');
        self::assertSame([null], array_column($after['hive_shop_settings'], 'vat_registrations_outside_eu'), 'An existing shop is registered nowhere outside the EU.');
        self::assertSame([215000], array_map(intval(...), array_column($after['hive_tax_rates'], 'rate_ppm')));
        self::assertSame([null], array_column($after['hive_shop_settings'], 'subdivision'), 'An existing seller is established in a whole country.');
        self::assertSame([1], array_map(intval(...), array_column($after['hive_shop_settings'], 'charges_tax')), 'The seller still charges tax.');
        self::assertSame('abroad', $this->connection->fetchOne('SELECT sales_region FROM hive_form_payment_settings WHERE form_uuid = ?', [$firstSettings]));
        self::assertSame([
            'role' => 'tax_id',
        ], json_decode((string) $this->connection->fetchOne('SELECT config FROM hive_fields WHERE uuid = ?', [$firstField]), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame([
            'taxCategory' => 'standard',
            'pricesExcludeTax' => true,
        ], json_decode((string) $this->connection->fetchOne('SELECT config FROM hive_fields WHERE uuid = ?', [$priceField]), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(
            array_map(static fn (array $line): array => [
                'id' => $line['id'],
                'tax_rate_ppm' => $line['tax_rate_basis_points'] === null ? null : (int) $line['tax_rate_basis_points'] * 100,
                'tax_jurisdiction' => $line['tax_country'],
                'tax_scheme' => $line['tax_scheme'] === null ? null : (Version20261215120000::NEUTRAL_TAX_SCHEMES[$line['tax_scheme']] ?? $line['tax_scheme']),
            ], $orderLines),
            array_map(static fn (array $line): array => [
                'id' => $line['id'],
                'tax_rate_ppm' => $line['tax_rate_ppm'] === null ? null : (int) $line['tax_rate_ppm'],
                'tax_jurisdiction' => $line['tax_jurisdiction'],
                'tax_scheme' => $line['tax_scheme'],
            ], $this->connection->fetchAllAssociative('SELECT id, tax_rate_ppm, tax_jurisdiction, tax_scheme FROM hive_order_lines ORDER BY id')),
        );
        unset($before['hive_fields'], $after['hive_fields'], $before['hive_orders'], $after['hive_orders'], $before['hive_tax_rates'], $after['hive_tax_rates'], $before['hive_form_payment_settings'], $after['hive_form_payment_settings'], $before['hive_shop_settings'], $after['hive_shop_settings'], $before['hive_order_lines'], $after['hive_order_lines']);
        self::assertSame($before, $after);
        self::assertSame([], $this->schemaDiff());
    }

    /**
     * The column 0.6 drops: the enabled flag that the published status replaced.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private static function withoutEnabledFlag(array $rows): array
    {
        $rows['fw_forms'] = array_map(static fn (array $row): array => array_diff_key($row, [
            'enabled' => true,
        ]), $rows['fw_forms'] ?? []);

        return $rows;
    }

    /**
     * The one value 0.6 changes on purpose: how visitors pay.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private static function withPaymentModesOf025(array $rows): array
    {
        $settings = array_map(static fn (array $row): array => [
            ...$row,
            'payment_mode' => $row['payment_mode'] === 'none' ? 'offline' : 'online',
        ], $rows['fw_form_payment_settings'] ?? []);
        usort($settings, static fn (array $a, array $b): int => serialize($a) <=> serialize($b));
        $rows['fw_form_payment_settings'] = $settings;

        return $rows;
    }

    /**
     * The grants of a 0.5 database after 0.6: the same ones under the new contexts, plus the permissions per task
     * for roles that had the matching access.
     *
     * @param array<string, string> $grants "role context" => permissions
     *
     * @return array<string, string>
     */
    private function expectedGrants(array $grants): array
    {
        $contexts = [
            'yiggle.dynamic_form_wizard_submissions' => 'yiggle.hive.submissions',
            'yiggle.dynamic_form_wizard_processing' => 'yiggle.hive.processing',
            'yiggle.dynamic_form_wizard' => 'yiggle.hive.forms',
        ];
        $expected = [];
        foreach ($grants as $roleContext => $permissions) {
            $expected[strtr($roleContext, $contexts)] = $permissions;
            [$role, $context] = explode(' ', $roleContext);
            $permissions = (int) $permissions;
            if ($context === 'yiggle.dynamic_form_wizard' && ($permissions & 64) !== 0) {
                $expected[$role . ' yiggle.hive.integrations'] = (string) ($permissions & 80);
                $expected[$role . ' yiggle.hive.payment'] = (string) ($permissions & 80);
                $expected[$role . ' yiggle.hive.shop_settings'] = (string) ($permissions & 80);
            }
            if ($context === 'yiggle.dynamic_form_wizard_submissions' && ($permissions & 64) !== 0) {
                $expected[$role . ' yiggle.hive.submissions_export'] = '64';
            }
        }
        ksort($expected);

        return $expected;
    }

    /**
     * Checks that every logged confirmation got an admin mail entry and that every entry is claimed at its send time,
     * then returns the entries as they were before.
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
     * Drops the columns later migrations added, all empty on an upgraded database, so the rows can be compared.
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
     * SQL that would bring the hive_ tables in line with the ORM mapping; empty when they match. Host tables are ignored.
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
                if (! str_starts_with($name, 'hive_')) {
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
        // pdo_mysql returns integer columns as int or string depending on driver and PHP version.
        return array_map(strval(...), $this->connection->fetchAllKeyValue($sql));
    }
}
