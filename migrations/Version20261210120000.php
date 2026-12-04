<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-989a: invoices and credit notes. A paying form says whether it sends an invoice (off for existing forms);
 * issued documents keep a snapshot in `fw_invoices`, numbered gap-free per series and year from
 * `fw_invoice_sequences`.
 *
 * Guarded by the `fw_invoices` table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261210120000 extends AbstractMigration
{
    private const string SETTINGS = 'fw_form_payment_settings';

    private const string ORDERS = 'fw_orders';

    private const string INVOICES = 'fw_invoices';

    private const string SEQUENCES = 'fw_invoice_sequences';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array SETTINGS_COLUMNS = [
        'invoice_mode' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'off',
            ]],
    ];

    /**
     * Index and key names are the ones the ORM mapping generates, so a fresh install and an upgrade end the same.
     *
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::INVOICES => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'type' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'number' => [
                    Types::STRING, [
                        'length' => 32,
                    ]],
                'issue_key' => [
                    Types::STRING, [
                        'length' => 64,
                    ]],
                'issued_at' => [Types::DATETIME_IMMUTABLE, []],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'net_cents' => [Types::INTEGER, []],
                'tax_cents' => [Types::INTEGER, []],
                'total_cents' => [Types::INTEGER, []],
                'seller' => [Types::JSON, []],
                'customer' => [Types::JSON, []],
                'line_items' => [Types::JSON, []],
                'vat_breakdown' => [Types::JSON, []],
                'credited_invoice_number' => [
                    Types::STRING, [
                        'length' => 32,
                        'notnull' => false,
                    ]],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_invoices_number' => ['number'],
                'fw_invoices_order_issue' => ['order_id', 'issue_key'],
            ],
            'indexes' => [
                'IDX_65950D2D8D9F6D38' => ['order_id'],
            ],
            'foreignKeys' => [
                'FK_65950D2D8D9F6D38' => ['order_id', self::ORDERS, 'id', 'SET NULL'],
            ],
        ],
        self::SEQUENCES => [
            'columns' => [
                'series' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'number_year' => [Types::INTEGER, []],
                'last_number' => [Types::INTEGER, []],
            ],
            'primary' => ['series', 'number_year'],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: invoices and credit notes with gap-free numbers, and whether a paying form sends an invoice';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::SETTINGS) || ! $schema->hasTable(self::ORDERS), 'fw_form_payment_settings or fw_orders does not exist: earlier migrations have not run.');
        $this->skipIf($schema->hasTable(self::INVOICES), 'Invoices are already installed.');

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
            MigrationSchema::withColumns($schema, self::SETTINGS, self::SETTINGS_COLUMNS),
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
        $this->skipIf(! $schema->hasTable(self::INVOICES), 'Invoices are not installed.');

        $to = MigrationSchema::withoutColumns($schema, self::SETTINGS, array_keys(self::SETTINGS_COLUMNS))
            ->edit()
            ->dropTableByUnquotedName(self::INVOICES)
            ->dropTableByUnquotedName(self::SEQUENCES)
            ->create();
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
