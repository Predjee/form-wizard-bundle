<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-991: availability per item with reservations. `fw_reservations` holds the places a submission takes of a form,
 * an option or another item, and a refund remembers whether it gives those places to someone else.
 *
 * Guarded by the `fw_reservations` table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261212120000 extends AbstractMigration
{
    private const string SUBMISSIONS = 'fw_submission';

    private const string REFUNDS = 'fw_refunds';

    private const string RESERVATIONS = 'fw_reservations';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array REFUND_COLUMNS = [
        'releases_places' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * Index and key names are the ones the ORM mapping generates, so a fresh install and an upgrade end the same.
     *
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::RESERVATIONS => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'item_reference' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'quantity' => [Types::INTEGER, []],
                'state' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'expires_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
                'released_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_reservations_submission_item' => ['submission_uuid', 'item_reference'],
            ],
            'indexes' => [
                'fw_reservations_item_state' => ['item_reference', 'state'],
                'IDX_6DD70D6143793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_6DD70D6143793BC9' => ['submission_uuid', self::SUBMISSIONS, 'uuid', 'CASCADE'],
            ],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: reservations of places per item, released on failed payments and refunds';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::SUBMISSIONS) || ! $schema->hasTable(self::REFUNDS), 'fw_submission or fw_refunds does not exist: earlier migrations have not run.');
        $this->skipIf($schema->hasTable(self::RESERVATIONS), 'Reservations are already installed.');

        $sm = $this->connection->createSchemaManager();
        $submissions = $schema->getTable(self::SUBMISSIONS);
        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        // Same charset and collation as the existing tables, or MySQL rejects the foreign key.
        foreach (['charset', 'collation'] as $option) {
            if ($submissions->hasOption($option)) {
                $options[$option] = $submissions->getOption($option);
            }
        }

        $to = MigrationSchema::withTables(
            MigrationSchema::withColumns($schema, self::REFUNDS, self::REFUND_COLUMNS),
            self::TABLES,
            $options,
        );
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::RESERVATIONS), 'Reservations are not installed.');

        $to = MigrationSchema::withoutColumns($schema, self::REFUNDS, array_keys(self::REFUND_COLUMNS))
            ->edit()
            ->dropTableByUnquotedName(self::RESERVATIONS)
            ->create();
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
