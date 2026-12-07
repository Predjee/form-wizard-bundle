<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\Hive\Migrations\Version20261215120000;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

require_once __DIR__ . '/../../../migrations/Version20261215120000.php';

/**
 * The rename to Yiggle Hive (FW-997c) on a filled SQLite database: same rows under the new table names, the same
 * grants under the new security contexts, keys named after the new tables, and back again.
 */
final class Version20261215120000Test extends TestCase
{
    private const string FORM = '0192e7a0-0000-7000-8000-000000000001';

    private const string OLD_FORM_CLASS = 'Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm';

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

    public function testEveryTableKeepsItsRowsUnderItsNewName(): void
    {
        $before = MigrationDatabase::rows($this->connection, $this->tables('fw_'));

        $this->migrate('up');

        self::assertSame([], $this->tables('fw_'));
        $after = MigrationDatabase::rows($this->connection, $this->tables('hive_'));
        self::assertCount(19, $after);
        foreach ($before as $table => $rows) {
            self::assertSame($rows, $after['hive_' . substr($table, 3)], $table);
        }
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hive_step_fields f JOIN hive_steps s ON s.uuid = f.step_uuid JOIN hive_forms w ON w.uuid = s.form_uuid'));
    }

    public function testKeysAreNamedAfterTheNewTables(): void
    {
        $this->migrate('up');

        $schemaManager = $this->connection->createSchemaManager();
        $indexes = array_map(
            static fn (\Doctrine\DBAL\Schema\Index $index): string => $index->getObjectName()->toString(),
            $schemaManager->introspectTable('hive_step_fields')->getIndexes(),
        );
        self::assertContains('IDX_' . strtoupper(dechex(crc32('hive_step_fields'))) . strtoupper(dechex(crc32('step_uuid'))), $indexes);
        self::assertContains('hive_discount_codes_code', array_map(
            static fn (\Doctrine\DBAL\Schema\Index $index): string => $index->getObjectName()->toString(),
            $schemaManager->introspectTable('hive_discount_codes')->getIndexes(),
        ));
        $foreignKeys = array_values($schemaManager->introspectTable('hive_steps')->getForeignKeys());
        self::assertCount(1, $foreignKeys);
        self::assertSame('hive_forms', $foreignKeys[0]->getReferencedTableName()->toString());
        self::assertSame('FK_' . strtoupper(dechex(crc32('hive_steps'))) . strtoupper(dechex(crc32('form_uuid'))), $foreignKeys[0]->getObjectName()?->toString());
    }

    public function testRoleGrantsPermissionsAndSuluRecordsMoveToTheNewNames(): void
    {
        $this->migrate('up');

        self::assertSame([
            '1 yiggle.hive.forms 120',
            '1 yiggle.hive.submissions_export 64',
            '2 yiggle.hive.submissions 72',
            '3 sulu.contact.people 64',
        ], $this->rows('SELECT idRoles, context, permissions FROM se_permissions ORDER BY idRoles, context'));
        self::assertSame(['Yiggle\Hive\Form\Domain\Model\WizardForm ' . self::FORM, 'App\Entity\Form other'], $this->rows('SELECT entityClass, entityId FROM se_access_controls ORDER BY id'));
        self::assertSame(['hive_forms yiggle.hive.forms', 'pages '], $this->rows('SELECT resourceKey, resourceSecurityContext FROM ac_activities ORDER BY id'));
        self::assertSame(['hive_forms yiggle.hive.forms'], $this->rows('SELECT resourceKey, resourceSecurityContext FROM tr_trash_items'));
        self::assertSame(['hive_forms pages'], $this->rows('SELECT resourceKey, referenceResourceKey FROM re_references'));
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate('up');

        $this->expectException(SkipMigration::class);
        $this->migrate('up');
    }

    public function testDownRestoresTheOldNames(): void
    {
        $before = MigrationDatabase::rows($this->connection, [...$this->tables('fw_'), 'se_permissions', 'se_access_controls', 'ac_activities', 'tr_trash_items', 're_references']);

        $this->migrate('up');
        $this->migrate('down');

        self::assertSame([], $this->tables('hive_'));
        self::assertSame($before, MigrationDatabase::rows($this->connection, [...$this->tables('fw_'), 'se_permissions', 'se_access_controls', 'ac_activities', 'tr_trash_items', 're_references']));
        self::assertSame('FK_' . strtoupper(dechex(crc32('fw_steps'))) . strtoupper(dechex(crc32('form_uuid'))), array_values($this->connection->createSchemaManager()->introspectTable('fw_steps')->getForeignKeys())[0]->getObjectName()?->toString());
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261215120000($this->connection, new NullLogger());
        $migration->{$direction}($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    /**
     * @return list<string>
     */
    private function tables(string $prefix): array
    {
        $tables = array_values(array_filter(
            $this->connection->createSchemaManager()->introspectTableNames(),
            static fn (\Doctrine\DBAL\Schema\Name\OptionallyQualifiedName $name): bool => str_starts_with($name->getUnqualifiedName()->getValue(), $prefix),
        ));
        $names = array_map(static fn (\Doctrine\DBAL\Schema\Name\OptionallyQualifiedName $name): string => $name->getUnqualifiedName()->getValue(), $tables);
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
            'CREATE TABLE se_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, context VARCHAR(255) NOT NULL, permissions INTEGER NOT NULL, idRoles INTEGER NOT NULL)',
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
        $this->connection->insert('fw_fields', [
            'uuid' => 'field',
            'name' => 'name',
            'label' => 'Name',
            'type' => 'text',
            'config' => '{}',
        ]);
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
        $this->connection->insert('fw_orders', [
            'id' => 'order',
            'submission_uuid' => 'submission',
            'currency' => 'EUR',
            'total_cents' => 4250,
            'state' => 'paid',
            'placed_at' => '2026-11-20 10:00:00',
        ]);

        foreach ([
            [1, 'yiggle.dynamic_form_wizard', 120],
            [1, 'yiggle.dynamic_form_wizard_submissions_export', 64],
            [2, 'yiggle.dynamic_form_wizard_submissions', 72],
            [3, 'sulu.contact.people', 64],
        ] as [$role, $context, $permissions]) {
            $this->connection->insert('se_permissions', [
                'idRoles' => $role,
                'context' => $context,
                'permissions' => $permissions,
            ]);
        }
        foreach ([[self::OLD_FORM_CLASS, self::FORM], ['App\Entity\Form', 'other']] as [$class, $id]) {
            $this->connection->insert('se_access_controls', [
                'permissions' => 64,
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
