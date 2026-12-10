<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Definition\StepDefinition;
use Yiggle\Hive\Migrations\Version20261215120000;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

require_once __DIR__ . '/../../../migrations/Version20261215120000.php';

/**
 * The 0.5 to 0.6 migration on a filled SQLite 0.5 database: the data moves of every step, the rename to
 * hive_* with the same rows and grants, and a development database that already ran part of it.
 */
final class Version20261215120000Test extends TestCase
{
    private const string FORM = '0192e7a0-0000-7000-8000-000000000001';

    private const int VIEW = 64;

    private const int ADD = 32;

    private const int EDIT = 16;

    private const int DELETE = 8;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection, until: Version20261215120000::class);
        $this->createSuluTables();
        $this->seed();
    }

    public function testEverySubmissionKeepsAReconstructedDefinitionOfItsForm(): void
    {
        $this->migrate();

        $hash = $this->connection->fetchOne("SELECT definition_hash FROM hive_submission WHERE uuid = 'submission'");
        self::assertIsString($hash);
        $record = $this->connection->fetchAssociative('SELECT form_uuid, definition, reconstructed FROM hive_form_definitions WHERE hash = ?', [$hash]);
        self::assertIsArray($record);
        self::assertSame(self::FORM, $record['form_uuid']);
        self::assertSame(1, (int) $record['reconstructed']);

        $definition = FormDefinition::fromArray(json_decode((string) $record['definition'], true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame($hash, $definition->hash());
        self::assertSame(['step'], array_map(static fn (StepDefinition $step): string => $step->uuid, $definition->steps));
        self::assertSame('Field', $definition->fields()[0]->label);
        self::assertTrue($definition->fields()[0]->required);
    }

    public function testFormsLoseTheEnabledColumnAndKeepTheirRows(): void
    {
        $this->migrate();

        self::assertFalse($this->connection->createSchemaManager()->introspectTableByUnquotedName('hive_forms')->hasColumn('enabled'));
        self::assertSame(['Summer camp'], $this->rows('SELECT title FROM hive_forms'));
    }

    public function testAnEarlier06DatabaseLosesTheEnabledColumn(): void
    {
        $this->migrate();
        $this->connection->executeStatement('ALTER TABLE hive_forms ADD COLUMN enabled BOOLEAN NOT NULL DEFAULT 1');

        $this->migrate();

        self::assertFalse($this->connection->createSchemaManager()->introspectTableByUnquotedName('hive_forms')->hasColumn('enabled'));
        self::assertSame(['Summer camp'], $this->rows('SELECT title FROM hive_forms'));
    }

    public function testEveryTableKeepsItsRowsUnderItsNewName(): void
    {
        $before = MigrationDatabase::rows($this->connection, $this->tables('fw_'));

        $this->migrate();

        self::assertSame([], $this->tables('fw_'));
        $after = MigrationDatabase::rows($this->connection, $this->tables('hive_'));
        self::assertCount(21, $after);
        foreach ($before as $table => $rows) {
            $renamed = $after['hive_' . substr($table, 3)];
            if ($table === 'fw_fields') {
                // Price fields get tax categories; testPriceFieldsGetTaxCategoriesAlsoInsideAGroup covers the values.
                $rows = array_map(static fn (array $row): array => array_diff_key($row, [
                    'config' => true,
                ]), $rows);
            }
            if ($table === 'fw_forms') {
                $rows = array_map(static fn (array $row): array => array_diff_key($row, [
                    'enabled' => true,
                ]), $rows);
            }
            if ($table === 'fw_sent_notifications') {
                $renamed = array_values(array_filter($renamed, static fn (array $row): bool => $row['type'] !== 'admin_notification'));
            }
            self::assertSame($rows, array_map(
                static fn (array $row): array => array_intersect_key($row, $rows[0] ?? []),
                $renamed,
            ), $table);
        }
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hive_step_fields f JOIN hive_steps s ON s.uuid = f.step_uuid JOIN hive_forms w ON w.uuid = s.form_uuid'));
        self::assertSame('form', $this->connection->fetchOne('SELECT kind FROM hive_forms'));
    }

    public function testKeysAreNamedAfterTheNewTables(): void
    {
        $this->migrate();

        $schemaManager = $this->connection->createSchemaManager();
        $indexNames = static fn (string $table): array => array_map(
            static fn (Index $index): string => $index->getObjectName()->toString(),
            $schemaManager->introspectTable($table)->getIndexes(),
        );
        self::assertContains(self::generated('IDX', 'hive_step_fields', 'step_uuid'), $indexNames('hive_step_fields'));
        self::assertContains('hive_discount_codes_code', $indexNames('hive_discount_codes'));
        self::assertContains('IDX_HIVE_TAX_RATES_LOOKUP', $indexNames('hive_tax_rates'));
        $foreignKeys = array_values($schemaManager->introspectTable('hive_steps')->getForeignKeys());
        self::assertCount(1, $foreignKeys);
        self::assertSame('hive_forms', $foreignKeys[0]->getReferencedTableName()->toString());
        self::assertSame(self::generated('FK', 'hive_steps', 'form_uuid'), $foreignKeys[0]->getObjectName()?->toString());
        $orderKeys = array_values($schemaManager->introspectTable('hive_order_lines')->getForeignKeys());
        self::assertSame('hive_orders', $orderKeys[0]->getReferencedTableName()->toString());
    }

    public function testRolesGetThePermissionsPerTaskUnderTheNewContexts(): void
    {
        $this->migrate();

        self::assertSame([
            '1 yiggle.hive.forms 120',
            '1 yiggle.hive.integrations 80',
            '1 yiggle.hive.payment 80',
            '1 yiggle.hive.shop_settings 80',
            '1 yiggle.hive.submissions 72',
            '1 yiggle.hive.submissions_export 64',
            '2 yiggle.hive.forms 64',
            '2 yiggle.hive.integrations 0',
            '2 yiggle.hive.payment 64',
            '2 yiggle.hive.shop_settings 64',
            '3 yiggle.hive.forms 16',
            '4 sulu.contact.people 64',
        ], $this->rows('SELECT idRoles, context, permissions FROM se_permissions ORDER BY idRoles, context'));
    }

    public function testPerFormPermissionsAndSuluRecordsMoveToTheNewNames(): void
    {
        $this->migrate();

        self::assertSame(['Yiggle\Hive\Form\Domain\Model\Form ' . self::FORM, 'App\Entity\Form other'], $this->rows('SELECT entityClass, entityId FROM se_access_controls ORDER BY id'));
        self::assertSame(['hive_forms yiggle.hive.forms', 'pages '], $this->rows('SELECT resourceKey, resourceSecurityContext FROM ac_activities ORDER BY id'));
        self::assertSame(['hive_forms yiggle.hive.forms'], $this->rows('SELECT resourceKey, resourceSecurityContext FROM tr_trash_items'));
        self::assertSame(['hive_forms pages'], $this->rows('SELECT resourceKey, referenceResourceKey FROM re_references'));
    }

    public function testExistingConfirmationsCoverTheAdminMail(): void
    {
        $this->migrate();

        self::assertSame([
            'submission admin_notification 2026-12-01 10:00:00 2026-12-01 10:00:00',
            'submission confirmation 2026-12-01 10:00:00 2026-12-01 10:00:00',
            'submission payment_failed 2026-12-01 11:00:00 2026-12-01 11:00:00',
        ], $this->rows('SELECT submission_uuid, type, claimed_at, sent_at FROM hive_sent_notifications ORDER BY type'));

        $this->connection->insert('hive_sent_notifications', [
            'claimed_at' => '2026-12-02 09:00:00',
            'type' => 'reminder',
            'submission_uuid' => 'submission',
        ]);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hive_sent_notifications WHERE sent_at IS NULL'));
    }

    public function testAnInvoiceOfAnEarlierBuildGetsEveryChangeSince(): void
    {
        [$seller, $customer, $lines, $rows] = Version20261215120000::invoiceSnapshot(
            [
                'companyName' => 'Shop',
                'vatNumber' => 'NL123456789B01',
                'chargesVat' => true,
            ],
            [
                'country' => 'BE',
                'vatNumber' => 'BE0123456789',
            ],
            [[
                'label' => 'Ticket',
                'grossCents' => 1210,
                'tax' => [
                    'category' => 'standard',
                    'rateBasisPoints' => 2100,
                    'country' => 'NL',
                    'scheme' => 'domestic',
                ],
            ]],
            [[
                'rateBasisPoints' => 2100,
                'scheme' => 'domestic',
                'country' => 'NL',
                'netCents' => 1000,
                'taxCents' => 210,
                'grossCents' => 1210,
            ]],
            neutralTax: true,
            taxNames: true,
        );

        self::assertSame([
            'companyName' => 'Shop',
            'taxNumber' => 'NL123456789B01',
            'chargesTax' => true,
        ], $seller);
        self::assertSame([
            'country' => 'BE',
            'taxId' => 'BE0123456789',
        ], $customer);
        self::assertSame([[
            'label' => 'Ticket',
            'grossMinor' => 1210,
            'tax' => [
                'category' => 'standard',
                'ratePpm' => 210000,
                'jurisdiction' => 'NL',
                'scheme' => 'origin',
                'name' => 'vat',
            ],
        ]], $lines);
        self::assertSame([[
            'ratePpm' => 210000,
            'scheme' => 'origin',
            'jurisdiction' => 'NL',
            'netMinor' => 1000,
            'taxMinor' => 210,
            'grossMinor' => 1210,
            'name' => 'vat',
        ]], $rows);
    }

    public function testPriceFieldsGetTaxCategoriesUnderTheirNewKeyAlsoInsideAGroup(): void
    {
        $this->migrate();

        self::assertSame([
            'exempt' => '{"taxCategory":"exempt"}',
            'field' => '{}',
            'group' => '{"fields":[{"name":"meal","config":{"taxCategory":"reduced"}},{"name":"gift","config":{"taxCategory":"zero"}}]}',
            'price' => '{"taxCategory":"standard","price":12.5}',
        ], $this->connection->fetchAllKeyValue('SELECT uuid, config FROM hive_fields ORDER BY uuid'));
    }

    public function testADatabaseThatRanPartOfItFinishes(): void
    {
        $this->connection->executeStatement('CREATE TABLE fw_orders (id VARCHAR(36) NOT NULL PRIMARY KEY, submission_uuid VARCHAR(36) NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE fw_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id VARCHAR(36) NOT NULL, tax_rate VARCHAR(10) DEFAULT NULL)');
        $this->connection->insert('fw_orders', [
            'id' => 'order',
            'submission_uuid' => 'submission',
        ]);
        foreach (['21', '9', '0', 'exempt', null] as $rate) {
            $this->connection->insert('fw_order_lines', [
                'order_id' => 'order',
                'tax_rate' => $rate,
            ]);
        }

        $this->migrate();

        self::assertSame([
            'standard 210000 NL origin',
            'reduced 90000 NL origin',
            'zero 0 NL origin',
            'exempt 0 NL exempt',
            '   ',
        ], $this->rows('SELECT tax_category, tax_rate_ppm, tax_jurisdiction, tax_scheme FROM hive_order_lines ORDER BY id'));
        $schemaManager = $this->connection->createSchemaManager();
        self::assertTrue($schemaManager->introspectTableByUnquotedName('hive_order_lines')->hasColumn('item_reference'));
        self::assertTrue($schemaManager->introspectTableByUnquotedName('hive_orders')->hasColumn('refunded_at'));
    }

    public function testPaymentModesBecomeHowVisitorsPay(): void
    {
        foreach ([
            'free' => 'none',
            'paid' => 'required',
            'later' => 'afterward',
        ] as $form => $mode) {
            $this->connection->insert('fw_form_payment_settings', [
                'form_uuid' => $form,
                'payment_mode' => $mode,
                'currency' => 'EUR',
                'discount_codes_enabled' => 0,
                'show_receipt' => 0,
            ]);
        }

        $this->migrate();

        self::assertSame(['free offline', 'later online', 'paid online'], $this->rows('SELECT form_uuid, payment_mode FROM hive_form_payment_settings ORDER BY form_uuid'));
    }

    public function testAnEarlier06DatabaseOnlyGetsThePaymentModes(): void
    {
        $this->migrate();
        $this->connection->insert('hive_form_payment_settings', [
            'form_uuid' => 'paid',
            'payment_mode' => 'required',
            'currency' => 'EUR',
            'discount_codes_enabled' => 0,
            'show_receipt' => 0,
        ]);

        $this->migrate();

        self::assertSame(['paid online'], $this->rows('SELECT form_uuid, payment_mode FROM hive_form_payment_settings'));
    }

    public function testAnEarlier06InvoiceGetsNeutralTaxNames(): void
    {
        self::assertSame([
            'category' => 'standard',
            'ratePpm' => 210000,
            'jurisdiction' => 'BE',
            'scheme' => 'destination',
            'supplyKind' => 'digital',
        ], Version20261215120000::neutralTax([
            'category' => 'standard',
            'rateBasisPoints' => 2100,
            'country' => 'BE',
            'scheme' => 'other_eu_country',
            'supplyKind' => 'digital',
        ]));
        self::assertSame([
            'ratePpm' => 0,
            'scheme' => 'zero_rated',
            'jurisdiction' => 'US',
            'netCents' => 1000,
        ], Version20261215120000::neutralTax([
            'rateBasisPoints' => 0,
            'scheme' => 'outside_eu',
            'country' => 'US',
            'netCents' => 1000,
        ]));
        $neutral = [
            'ratePpm' => 90000,
            'scheme' => 'origin',
            'jurisdiction' => 'NL',
        ];
        self::assertSame($neutral, Version20261215120000::neutralTax($neutral));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate();

        $this->expectException(SkipMigration::class);
        $this->migrate();
    }

    public function testCannotBeRolledBack(): void
    {
        $this->migrate();

        $this->expectException(IrreversibleMigration::class);
        new Version20261215120000($this->connection, new NullLogger())->down($this->connection->createSchemaManager()->introspectSchema());
    }

    private function migrate(): void
    {
        $migration = new Version20261215120000($this->connection, new NullLogger());
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    private static function generated(string $prefix, string $table, string $column): string
    {
        return $prefix . '_' . strtoupper(dechex(crc32($table))) . strtoupper(dechex(crc32($column)));
    }

    /**
     * @return list<string>
     */
    private function tables(string $prefix): array
    {
        $names = array_map(
            static fn (OptionallyQualifiedName $name): string => $name->getUnqualifiedName()->getValue(),
            $this->connection->createSchemaManager()->introspectTableNames(),
        );
        $names = array_values(array_filter($names, static fn (string $name): bool => str_starts_with($name, $prefix)));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function rows(string $query): array
    {
        return array_map(
            static fn (array $row): string => implode(' ', array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', $row)),
            $this->connection->fetchAllNumeric($query),
        );
    }

    private function createSuluTables(): void
    {
        foreach ([
            'CREATE TABLE se_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, context VARCHAR(191) NOT NULL, permissions SMALLINT NOT NULL, idRoles INTEGER NOT NULL, UNIQUE (context, idRoles))',
            'CREATE TABLE se_access_controls (id INTEGER PRIMARY KEY AUTOINCREMENT, permissions INTEGER NOT NULL, entityId VARCHAR(36) NOT NULL, entityClass VARCHAR(191) NOT NULL, idRoles INTEGER NOT NULL)',
            'CREATE TABLE ac_activities (id INTEGER PRIMARY KEY AUTOINCREMENT, resourceKey VARCHAR(191) NOT NULL, resourceId VARCHAR(191) NOT NULL, resourceSecurityContext VARCHAR(191) DEFAULT NULL)',
            'CREATE TABLE tr_trash_items (id INTEGER PRIMARY KEY AUTOINCREMENT, resourceKey VARCHAR(191) NOT NULL, resourceId VARCHAR(191) NOT NULL, resourceSecurityContext VARCHAR(191) DEFAULT NULL)',
            'CREATE TABLE re_references (id INTEGER PRIMARY KEY AUTOINCREMENT, resourceKey VARCHAR(191) NOT NULL, resourceId VARCHAR(191) NOT NULL, referenceResourceKey VARCHAR(191) NOT NULL, referenceResourceId VARCHAR(191) NOT NULL)',
        ] as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    private function seed(): void
    {
        $this->connection->insert('fw_forms', [
            'uuid' => self::FORM,
            'title' => 'Summer camp',
            'enabled' => 1,
            'show_summary' => 1,
            'disable_admin_mails' => 0,
            'disable_customer_mails' => 0,
            'include_form_copy_in_customer_mail' => 0,
            'revision' => 3,
            'render_variant' => 'default',
        ]);
        $this->connection->insert('fw_steps', [
            'uuid' => 'step',
            'title' => 'You',
            'position' => 0,
            'step_instruction' => '',
            'form_uuid' => self::FORM,
        ]);
        foreach ([
            'field' => '{}',
            'price' => '{"vatRate":"21","price":12.5}',
            'group' => '{"fields":[{"name":"meal","config":{"vatRate":"9"}},{"name":"gift","config":{"vatRate":"0"}}]}',
            'exempt' => '{"vatRate":"exempt"}',
        ] as $uuid => $config) {
            $this->connection->insert('fw_fields', [
                'uuid' => $uuid,
                'name' => $uuid,
                'label' => ucfirst($uuid),
                'type' => 'text',
                'config' => $config,
            ]);
        }
        $this->connection->insert('fw_step_fields', [
            'uuid' => 'step-field',
            'position' => 0,
            'required' => 1,
            'include_in_admin_mail' => 1,
            'include_in_customer_mail' => 1,
            'width' => 12,
            'step_uuid' => 'step',
            'field_uuid' => 'field',
        ]);
        $this->connection->insert('fw_submission', [
            'uuid' => 'submission',
            'data' => '{"step":{"name":"Katherine"}}',
            'created_at' => '2026-11-20 10:00:00',
            'status' => 'completed',
            'form_uuid' => self::FORM,
        ]);
        foreach ([['confirmation', '2026-12-01 10:00:00'], ['payment_failed', '2026-12-01 11:00:00']] as [$type, $sentAt]) {
            $this->connection->insert('fw_sent_notifications', [
                'submission_uuid' => 'submission',
                'type' => $type,
                'sent_at' => $sentAt,
            ]);
        }

        // Role 1 edits forms and views submissions, role 2 only views forms and already had integrations taken away,
        // role 3 has edit without view on forms (Sulu allows ticking that), role 4 is another bundle's.
        foreach ([
            [1, 'yiggle.dynamic_form_wizard', self::VIEW | self::ADD | self::EDIT | self::DELETE],
            [1, 'yiggle.dynamic_form_wizard_submissions', self::VIEW | self::DELETE],
            [2, 'yiggle.dynamic_form_wizard', self::VIEW],
            [2, 'yiggle.dynamic_form_wizard_integrations', 0],
            [3, 'yiggle.dynamic_form_wizard', self::EDIT],
            [4, 'sulu.contact.people', self::VIEW],
        ] as [$role, $context, $permissions]) {
            $this->connection->insert('se_permissions', [
                'idRoles' => $role,
                'context' => $context,
                'permissions' => $permissions,
            ]);
        }
        foreach ([['Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm', self::FORM], ['App\Entity\Form', 'other']] as [$class, $id]) {
            $this->connection->insert('se_access_controls', [
                'permissions' => self::VIEW,
                'entityId' => $id,
                'entityClass' => $class,
                'idRoles' => 2,
            ]);
        }
        $this->connection->insert('ac_activities', [
            'resourceKey' => 'fw_forms',
            'resourceId' => self::FORM,
            'resourceSecurityContext' => 'yiggle.dynamic_form_wizard',
        ]);
        $this->connection->insert('ac_activities', [
            'resourceKey' => 'pages',
            'resourceId' => 'page',
        ]);
        $this->connection->insert('tr_trash_items', [
            'resourceKey' => 'fw_forms',
            'resourceId' => self::FORM,
            'resourceSecurityContext' => 'yiggle.dynamic_form_wizard',
        ]);
        $this->connection->insert('re_references', [
            'resourceKey' => 'fw_forms',
            'resourceId' => self::FORM,
            'referenceResourceKey' => 'pages',
            'referenceResourceId' => 'page',
        ]);
    }
}
