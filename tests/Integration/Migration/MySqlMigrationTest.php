<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\Hive\Migrations\Version20261215120000;
use Yiggle\Hive\Migrations\Version20270101120000;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Tests\Kernel\IsolatedKernel;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

/**
 * Bundle migrations on a real MySQL or MariaDB server: an empty database and the databases of the
 * released versions 0.4.2, 0.5.0 and 0.6.0 all end on exactly the schema of the ORM mapping, the check
 * `doctrine:schema:validate` does, without losing a row.
 *
 * Runs only when HIVE_TEST_MYSQL_URL points to a database whose name ends in "_test"; every table in it is dropped.
 */
final class MySqlMigrationTest extends TestCase
{
    private const string PAID_FORM = '01a237a9-5b36-72e6-a28d-a953996d033c';

    private const string TAXED_FORM = '01a237a9-4a46-7523-b6bd-6e540426452e';

    private const string ANSWERED_STEP = '0192e7a0-0000-7000-8000-00000000a002';

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = MigrationDatabase::connect();
        if ($connection === null) {
            self::markTestSkipped('Set HIVE_TEST_MYSQL_URL to run the MySQL migration tests.');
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
        $before = $this->withTaxCategoriesAndChips(self::withRenamedFieldTypes(self::withoutEnabledFlag(self::withPaymentModesOf025(MigrationDatabase::rows($this->connection, $tables)))));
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
            self::assertMatchesRegularExpression('/^[2-9A-Z]{4}-[2-9A-Z]{4}$/', (string) $submission['reference'], 'Every submission gets a reference.');
            self::assertMatchesRegularExpression('/^' . preg_quote(mb_strtolower((string) $submission['reference']), '/') . '( |$)/', (string) $submission['search_text'], 'Every submission is found by its reference.');
            self::assertIsString($submission['answer_keys'], 'Every submission keeps the choices the inbox filters on.');
            unset($after['hive_submission'][$index]['definition_hash'], $after['hive_submission'][$index]['reference'], $after['hive_submission'][$index]['search_text'], $after['hive_submission'][$index]['answer_keys']);
        }
        $ada = (string) $this->connection->fetchOne("SELECT search_text FROM hive_submission WHERE uuid = '01a237a9-4b4c-76d0-80ae-32386a68a57b'");
        foreach (['ada lovelace', 'ada@example.test', 'adult', 'ada medium byron large'] as $shown) {
            self::assertStringContainsString($shown, $ada, 'An answer is found as the inbox shows it.');
        }
        foreach (['fullname', 'participants', '0192e7a0', 'm l'] as $hidden) {
            self::assertStringNotContainsString($hidden, $ada, 'Names, step ids and option values are not searched.');
        }
        $adaChoices = (string) $this->connection->fetchOne("SELECT answer_keys FROM hive_submission WHERE uuid = '01a237a9-4b4c-76d0-80ae-32386a68a57b'");
        foreach ([['ticket', 'adult'], ['lunch', '1'], ['participants::size', 'm'], ['participants::size', 'l']] as [$question, $value]) {
            self::assertStringContainsString(AnswerKeys::needle(self::ANSWERED_STEP . '::' . $question, $value), $adaChoices, 'A choice is found by the inbox filter.');
        }
        $handledForms = array_column(array_filter($after['hive_submission'], static fn (array $row): bool => $row['handled_at'] !== null), 'form_uuid');
        self::assertNotSame([], $handledForms, 'The 0.5 database has a handled submission.');
        foreach ($after['hive_forms'] as $index => $form) {
            self::assertSame(\in_array($form['uuid'], $handledForms, true), (bool) $form['follow_up'], 'Only a form with a handled submission follows up.');
            unset($after['hive_forms'][$index]['follow_up']);
        }
        $after = $this->withoutColumns($after, [
            'hive_discount_codes' => ['series_uuid', 'held_by', 'held_until', 'used_by'],
        ]);
        self::assertSame(array_combine($renamed, $before), $this->withoutDefaults($after, [
            'hive_forms' => [
                'kind' => 'form',
                'place_per_row_of' => null,
            ],
            'hive_steps' => [
                'kind_step' => null,
            ],
            'hive_form_payment_settings' => [
                'buyers' => null,
                'sales_region' => null,
                'invoice_mode' => 'off',
            ],
            'hive_submission_payment' => [
                'charged_back_cents' => 0,
                'charged_back_at' => null,
            ],
        ]));

        $grantsAfter = $this->keyValue("SELECT CONCAT(idRoles, ' ', context), permissions FROM se_permissions WHERE context LIKE 'yiggle.%'");
        ksort($grantsAfter);
        self::assertSame($this->expectedGrants($grants), $grantsAfter);
        self::assertSame(array_map(static fn (string $key): string => str_replace('fw_forms', 'hive_forms', $key), $references), $this->keyValue('SELECT id, resourceKey FROM re_references'));

        self::assertSame(
            ['1 hive_forms yiggle.hive.forms', '2 pages '],
            $this->connection->fetchFirstColumn("SELECT CONCAT(id, ' ', resourceKey, ' ', COALESCE(resourceSecurityContext, '')) FROM ac_activities ORDER BY id"),
        );
        self::assertSame(['hive_forms yiggle.hive.forms'], $this->connection->fetchFirstColumn("SELECT CONCAT(resourceKey, ' ', resourceSecurityContext) FROM tr_trash_items"));
        self::assertSame(
            ['reduced', 'true', 'standard'],
            $this->connection->fetchFirstColumn("SELECT JSON_UNQUOTE(JSON_EXTRACT(config, path)) FROM hive_fields, (SELECT '$.taxCategory' AS path UNION ALL SELECT '$.pricesExcludeTax') AS paths WHERE name IN ('insurance', 'lunch') AND JSON_EXTRACT(config, path) IS NOT NULL ORDER BY name, path DESC"),
        );
        self::assertStringContainsString('data-hive-variable="name"', (string) $this->connection->fetchOne('SELECT mail_text_admin FROM hive_forms WHERE uuid = ?', [self::PAID_FORM]));
        self::assertSame([\Yiggle\Hive\Form\Domain\Model\Form::class], $this->connection->fetchFirstColumn('SELECT entityClass FROM se_access_controls'));
    }

    /**
     * A 0.6 database: the answers most forms give move to the shop, the others stay the form's own, and what a form
     * sold lands on its price fields only.
     */
    public function testV060CustomersMoveToTheShopAndSupplyKindsToPriceFields(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V050);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection, Version20270101120000::class);
        $this->connection->executeStatement(
            "INSERT INTO hive_shop_settings (id, country, payment_term_days, charges_tax, invoice_prefix, invoice_number_with_year, invoice_number_digits, updated_at) VALUES (1, 'NL', 14, 1, '', 1, 5, '2026-12-01 10:00:00')",
        );
        $forms = $this->connection->fetchFirstColumn('SELECT form_uuid FROM hive_form_payment_settings WHERE form_uuid <> ? ORDER BY form_uuid', [self::PAID_FORM]);
        self::assertCount(5, $forms);
        $abroad = \array_slice($forms, 0, 4);
        $this->connection->executeStatement(
            "UPDATE hive_form_payment_settings SET buyers = 'consumers_and_businesses', sales_region = 'abroad' WHERE form_uuid IN (?, ?, ?, ?)",
            $abroad,
        );
        $this->connection->executeStatement("UPDATE hive_form_payment_settings SET supply_kind = 'digital' WHERE form_uuid = ?", [self::TAXED_FORM]);
        $priced = $this->connection->fetchFirstColumn(
            'SELECT fields.uuid FROM hive_fields fields JOIN hive_step_fields step_fields ON step_fields.field_uuid = fields.uuid JOIN hive_steps steps ON steps.uuid = step_fields.step_uuid'
            . " WHERE steps.form_uuid = ? AND JSON_CONTAINS_PATH(fields.config, 'one', '$.taxCategory', '$.optionSource') ORDER BY fields.uuid",
            [self::TAXED_FORM],
        );
        self::assertNotSame([], $priced, 'The 0.5 database has a form with taxed prices.');
        $fieldsBefore = $this->keyValue('SELECT uuid, config FROM hive_fields');

        MigrationDatabase::rerunLatest($this->connection);
        MigrationDatabase::rerunLatest($this->connection);

        self::assertSame([], $this->schemaDiff());
        self::assertSame(['consumers_and_businesses', 'abroad'], array_values((array) $this->connection->fetchAssociative('SELECT buyers, sales_region FROM hive_shop_settings')));
        foreach ($this->connection->fetchAllAssociative('SELECT form_uuid, buyers, sales_region FROM hive_form_payment_settings') as $row) {
            $expected = \in_array($row['form_uuid'], $abroad, true) ? [null, null] : ['consumers', 'home_country'];
            self::assertSame($expected, [$row['buyers'], $row['sales_region']], (string) $row['form_uuid']);
        }

        foreach ($this->keyValue('SELECT uuid, config FROM hive_fields') as $uuid => $config) {
            $before = json_decode($fieldsBefore[$uuid], true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($before);
            $expected = \in_array($uuid, $priced, true) ? Version20270101120000::withSupplyKind($before, 'digital') : $before;
            // MySQL stores the keys of a JSON object in its own order.
            self::assertEquals($expected, json_decode($config, true, flags: \JSON_THROW_ON_ERROR), $uuid);
        }
        self::assertSame(
            array_fill(0, \count($priced), 'digital'),
            $this->connection->fetchFirstColumn('SELECT JSON_UNQUOTE(JSON_EXTRACT(config, ?)) FROM hive_fields WHERE uuid IN (?) ORDER BY uuid', ['$.supplyKind', $priced], [
                1 => ArrayParameterType::STRING,
            ]),
        );
    }

    /**
     * A 0.6 order keeps the payment its refunds went to, otherwise the first one paid; an order nobody paid keeps none.
     */
    public function testV060OrdersKeepThePaymentThatPaidThemAndTheInvoiceTheyGot(): void
    {
        MigrationDatabase::load($this->connection, MigrationDatabase::V050);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection, Version20270101120000::class);
        [$paidTwice, $refunded, $cancelled] = $this->connection->fetchFirstColumn('SELECT uuid FROM hive_submission ORDER BY uuid LIMIT 3');
        $this->connection->executeStatement('DELETE FROM hive_submission_payment WHERE submission_uuid IN (?, ?, ?)', [$paidTwice, $refunded, $cancelled]);
        $payments = [
            'p-first' => [$paidTwice, 'completed', '2026-12-01 10:00:00'],
            'p-second' => [$paidTwice, 'completed', '2026-12-01 11:00:00'],
            'p-kept' => [$refunded, 'completed', '2026-12-01 12:00:00'],
            'p-refunded' => [$refunded, 'completed', '2026-12-01 13:00:00'],
            'p-late' => [$cancelled, 'completed', '2026-12-01 14:00:00'],
        ];
        foreach ($payments as $id => [$submission, $status, $paidAt]) {
            $this->connection->executeStatement(
                "INSERT INTO hive_submission_payment (id, submission_uuid, amount_cents, currency, provider, status, created_at, paid_at) VALUES (?, ?, 1000, 'EUR', 'fake', ?, ?, ?)",
                [$id, $submission, $status, $paidAt, $paidAt],
            );
        }
        foreach ([
            'o-twice' => [$paidTwice, 'paid'],
            'o-refunded' => [$refunded, 'partially_refunded'],
            'o-cancelled' => [$cancelled, 'placed'],
        ] as $id => [$submission, $state]) {
            $this->connection->executeStatement(
                "INSERT INTO hive_orders (id, submission_uuid, currency, total_cents, state, placed_at) VALUES (?, ?, 'EUR', 1000, ?, '2026-12-01 09:00:00')",
                [$id, $submission, $state],
            );
        }
        $this->connection->executeStatement(
            "INSERT INTO hive_refunds (id, order_id, payment_id, sequence, idempotency_key, amount_cents, currency, status, line_items, requested_at) VALUES ('r-1', 'o-refunded', 'p-refunded', 1, 'dialog', 500, 'EUR', 'refunded', '[]', '2026-12-02 09:00:00')",
        );

        $this->connection->executeStatement(
            "INSERT INTO hive_invoices (id, type, number, order_id, issue_key, issued_at, currency, net_cents, tax_cents, total_cents, seller, customer, line_items, vat_breakdown) VALUES ('i-1', 'invoice', '2026-00001', 'o-twice', 'invoice', '2026-12-01 10:00:00', 'EUR', 1000, 0, 1000, '{}', '{}', '[]', '[]')",
        );

        MigrationDatabase::rerunLatest($this->connection);

        self::assertSame([
            'o-cancelled' => '',
            'o-refunded' => 'p-refunded',
            'o-twice' => 'p-first',
        ], $this->keyValue('SELECT id, paid_by_payment_id FROM hive_orders ORDER BY id'));
        self::assertSame([
            'o-cancelled' => '0',
            'o-refunded' => '0',
            'o-twice' => '1',
        ], $this->keyValue('SELECT id, invoice_owed FROM hive_orders ORDER BY id'), 'Only an order with an invoice is known to be owed one.');
    }

    /**
     * What 0.6 rewrites in the rows an editor of 0.5.0 saved: VAT rates become tax categories and variable chips
     * take the new attribute.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function withTaxCategoriesAndChips(array $rows): array
    {
        $fields = array_map(function (array $row): array {
            $config = json_decode((string) $row['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config) || ! str_contains((string) $row['config'], 'vatRate')) {
                return $row;
            }
            $rewritten = json_encode(Version20261215120000::taxSettings($config), \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR);

            // MySQL normalises a JSON column; MariaDB keeps the text the migration wrote.
            return [
                ...$row,
                'config' => $this->connection->getDatabasePlatform() instanceof MariaDBPlatform
                    ? $rewritten
                    : $this->connection->fetchOne('SELECT CAST(? AS JSON)', [$rewritten]),
            ];
        }, $rows['fw_fields'] ?? []);
        $forms = array_map(static fn (array $row): array => array_map(
            static fn (mixed $value): mixed => \is_string($value) ? str_replace('data-fw-variable', 'data-hive-variable', $value) : $value,
            $row,
        ), $rows['fw_forms'] ?? []);
        foreach ([
            'fw_fields' => $fields,
            'fw_forms' => $forms,
        ] as $table => $tableRows) {
            usort($tableRows, static fn (array $a, array $b): int => serialize($a) <=> serialize($b));
            $rows[$table] = $tableRows;
        }

        return $rows;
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
     * The field type key 0.6 renames.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private static function withRenamedFieldTypes(array $rows): array
    {
        $rows['fw_fields'] = array_map(static fn (array $row): array => [
            ...$row,
            'type' => $row['type'] === 'wizard_repeatable_group' ? 'repeatable_group' : $row['type'],
        ], $rows['fw_fields'] ?? []);

        return $rows;
    }

    /**
     * How visitors pay, which 0.6 changes on purpose.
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
