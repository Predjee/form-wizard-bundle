<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-983: orders with stored lines. Adds `fw_orders` (one per submission with a price) and `fw_order_lines`.
 * Existing submissions get no order: their receipts are still recalculated from the form, so there is no backfill.
 *
 * Guarded by the `fw_orders` table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261205120000 extends AbstractMigration
{
    private const string ORDERS = 'fw_orders';

    private const string LINES = 'fw_order_lines';

    /**
     * Index and key names are the ones the ORM mapping generates, so a fresh install and an upgrade end the same.
     *
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::ORDERS => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'total_cents' => [Types::INTEGER, []],
                'state' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'placed_at' => [Types::DATETIME_IMMUTABLE, []],
                'paid_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'cancelled_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'UNIQ_EE95B11A43793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_EE95B11A43793BC9' => ['submission_uuid', 'fw_submission', 'uuid', 'CASCADE'],
            ],
        ],
        self::LINES => [
            'columns' => [
                'id' => [
                    Types::INTEGER, [
                        'autoincrement' => true,
                    ]],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'position' => [Types::INTEGER, []],
                'kind' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'label' => [Types::TEXT, []],
                'description' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'group_key' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'group_title' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'item_title' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'quantity' => [Types::INTEGER, []],
                'unit_price_cents' => [Types::INTEGER, []],
                'unit_price_includes_tax' => [Types::BOOLEAN, []],
                'discount_share_cents' => [Types::INTEGER, []],
                'net_cents' => [Types::INTEGER, []],
                'tax_cents' => [Types::INTEGER, []],
                'gross_cents' => [Types::INTEGER, []],
                'tax_rate' => [
                    Types::STRING, [
                        'length' => 10,
                        'notnull' => false,
                    ]],
                'source_field' => [
                    Types::STRING, [
                        'length' => 36,
                        'notnull' => false,
                    ]],
                'source_key' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'source_option' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'indexes' => [
                'IDX_8BD44B7E8D9F6D38' => ['order_id'],
            ],
            'foreignKeys' => [
                'FK_8BD44B7E8D9F6D38' => ['order_id', self::ORDERS, 'id', 'CASCADE'],
            ],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: orders with stored lines';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable('fw_submission'), 'fw_submission does not exist: Version20261125120000 has not run.');
        $this->skipIf($schema->hasTable(self::ORDERS), 'Orders are already installed.');

        $sm = $this->connection->createSchemaManager();
        $submissions = $schema->getTable('fw_submission');
        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        // Same charset and collation as the existing tables, or MySQL rejects the foreign key.
        foreach (['charset', 'collation'] as $option) {
            if ($submissions->hasOption($option)) {
                $options[$option] = $submissions->getOption($option);
            }
        }

        $to = MigrationSchema::withTables($schema, self::TABLES, $options);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::ORDERS), 'Orders are not installed.');

        $sm = $this->connection->createSchemaManager();
        $to = $schema->edit()
            ->dropTableByUnquotedName(self::LINES)
            ->dropTableByUnquotedName(self::ORDERS)
            ->create();

        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
