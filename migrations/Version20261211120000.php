<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-990a: refunds from the admin. Each refund is stored in `fw_refunds` with its lines, amount and provider status;
 * an order remembers when it was last (partially) refunded.
 *
 * Guarded by the `fw_refunds` table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261211120000 extends AbstractMigration
{
    private const string ORDERS = 'fw_orders';

    private const string PAYMENTS = 'fw_submission_payment';

    private const string REFUNDS = 'fw_refunds';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_COLUMNS = [
        'refunded_at' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
    ];

    /**
     * Index and key names are the ones the ORM mapping generates, so a fresh install and an upgrade end the same.
     *
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::REFUNDS => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'status' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'provider_reference' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'settled_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'sequence' => [Types::INTEGER, []],
                'idempotency_key' => [
                    Types::STRING, [
                        'length' => 64,
                    ]],
                'amount_cents' => [Types::INTEGER, []],
                'line_items' => [Types::JSON, []],
                'requested_at' => [Types::DATETIME_IMMUTABLE, []],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'payment_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_refunds_order_key' => ['order_id', 'idempotency_key'],
                'fw_refunds_order_sequence' => ['order_id', 'sequence'],
            ],
            'indexes' => [
                'IDX_C43EB6908D9F6D38' => ['order_id'],
                'IDX_C43EB6904C3A3BB' => ['payment_id'],
            ],
            'foreignKeys' => [
                'FK_C43EB6908D9F6D38' => ['order_id', self::ORDERS, 'id', 'CASCADE'],
                'FK_C43EB6904C3A3BB' => ['payment_id', self::PAYMENTS, 'id', 'CASCADE'],
            ],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: refunds from the admin, with their lines and provider status';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::ORDERS) || ! $schema->hasTable(self::PAYMENTS), 'fw_orders or fw_submission_payment does not exist: earlier migrations have not run.');
        $this->skipIf($schema->hasTable(self::REFUNDS), 'Refunds are already installed.');

        $sm = $this->connection->createSchemaManager();
        $orders = $schema->getTable(self::ORDERS);
        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        // Same charset and collation as the existing tables, or MySQL rejects the foreign key.
        foreach (['charset', 'collation'] as $option) {
            if ($orders->hasOption($option)) {
                $options[$option] = $orders->getOption($option);
            }
        }

        $to = MigrationSchema::withTables(
            MigrationSchema::withColumns($schema, self::ORDERS, self::ORDER_COLUMNS),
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
        $this->skipIf(! $schema->hasTable(self::REFUNDS), 'Refunds are not installed.');

        $to = MigrationSchema::withoutColumns($schema, self::ORDERS, array_keys(self::ORDER_COLUMNS))
            ->edit()
            ->dropTableByUnquotedName(self::REFUNDS)
            ->create();
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
