<?php

declare(strict_types=1);

namespace Yiggle\Hive\Migrations;

use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * 0.6 to 0.7 in one migration, as every release ships at most one. In order:
 *
 * - The shop settings get who buys and where the customers are; a form's answers become an exception to them.
 * - The shop settings get the seller's Peppol ID, empty: it is derived from the registration numbers.
 * - Data: the shop takes the answers most forms give, and a form that gives those follows the shop. What a form sold
 *   moves onto its price fields, so every price keeps its VAT.
 * - The form's supply kind goes.
 * - Payments and orders record a chargeback.
 * - An order records the payment it keeps: the one its refunds went to, otherwise the first that was paid.
 * - An order records that it is owed an invoice. Of the 0.6 orders only those that have one are known to be owed it.
 * - An order records the name, street, postal code, city and reference its invoice is made out to; a 0.6 order has
 *   none, so its invoice holds only what 0.6 stored and cannot become an e-invoice to a Dutch business.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 */
final class Version20270101120000 extends AbstractMigration
{
    private const string ADMISSION = 'admission';

    private const string SUPPLY_KIND_KEY = 'supplyKind';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array SHOP_CUSTOMERS_COLUMNS = [
        'buyers' => [
            Types::STRING, [
                'length' => 30,
                'default' => 'consumers',
            ]],
        'sales_region' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'home_country',
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array PAYMENT_CHARGEBACK_COLUMNS = [
        'charged_back_cents' => [
            Types::INTEGER, [
                'default' => 0,
            ]],
        'charged_back_at' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_CHARGEBACK_COLUMNS = [
        'charged_back_at' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_KEPT_PAYMENT_COLUMNS = [
        'paid_by_payment_id' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_INVOICE_OWED_COLUMNS = [
        'invoice_owed' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_BILLING_COLUMNS = [
        'billing_name' => [
            Types::STRING, [
                'length' => 160,
                'notnull' => false,
            ]],
        'billing_street' => [
            Types::STRING, [
                'length' => 160,
                'notnull' => false,
            ]],
        'billing_postal_code' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
        'billing_city' => [
            Types::STRING, [
                'length' => 80,
                'notnull' => false,
            ]],
        'billing_reference' => [
            Types::STRING, [
                'length' => 100,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array SHOP_ELECTRONIC_ADDRESS_COLUMNS = [
        'electronic_address' => [
            Types::STRING, [
                'length' => 64,
                'notnull' => false,
            ]],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Yiggle Hive 0.7: who buys and where in the shop settings, what is sold on the price fields, chargebacks, the payment an order keeps, the invoice an order is owed, the billing details of an order, the Peppol ID of the seller';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable('hive_form_payment_settings'), 'hive_form_payment_settings does not exist: earlier migrations have not run.');
        $this->skipIf(! $schema->getTable('hive_form_payment_settings')->hasColumn('supply_kind'), 'The database is already on 0.7.');

        $to = $this->migrateTo($schema, self::withFormCustomersOptional(MigrationSchema::withColumns($schema, 'hive_shop_settings', self::SHOP_CUSTOMERS_COLUMNS)));
        $this->customersToTheShop();
        $to = $this->migrateTo($to, MigrationSchema::withColumns($to, 'hive_shop_settings', self::SHOP_ELECTRONIC_ADDRESS_COLUMNS));
        $this->supplyKindsToPriceFields();
        $to = $this->migrateTo($to, self::withoutFormSupplyKind($to));
        $to = $this->migrateTo($to, self::withChargebacks($to));
        if ($to->hasTable('hive_orders')) {
            $to = $this->migrateTo($to, MigrationSchema::withColumns($to, 'hive_orders', self::ORDER_KEPT_PAYMENT_COLUMNS));
            $this->keptPaymentsToOrders();
            $to = $this->migrateTo($to, MigrationSchema::withColumns($to, 'hive_orders', self::ORDER_INVOICE_OWED_COLUMNS));
            $this->invoicedOrdersOwedTheirInvoice();
            $this->migrateTo($to, MigrationSchema::withColumns($to, 'hive_orders', self::ORDER_BILLING_COLUMNS));
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('0.7 cannot be folded back into 0.6; restore a database backup instead.');
    }

    /**
     * Writes what a form sold on a price field, also inside a repeatable group: on every field with a tax category or
     * an option source, and every row with a tax category, unless it already says what it sells.
     *
     * @param array<mixed> $config
     * @return array<mixed>
     */
    public static function withSupplyKind(array $config, string $kind): array
    {
        $priced = \array_key_exists('taxCategory', $config) || \array_key_exists('optionSource', $config);
        if ($priced && ! \array_key_exists(self::SUPPLY_KIND_KEY, $config)) {
            $config[self::SUPPLY_KIND_KEY] = $kind;
        }
        if (\is_array($config['rowFields'] ?? null)) {
            $config['rowFields'] = array_map(
                static fn (mixed $row): mixed => \is_array($row) && \array_key_exists('taxCategory', $row) ? self::withSupplyKind($row, $kind) : $row,
                $config['rowFields'],
            );
        }

        return $config;
    }

    private static function withFormCustomersOptional(Schema $schema): Schema
    {
        return $schema->edit()->modifyTableByUnquotedName('hive_form_payment_settings', static function (TableEditor $editor): void {
            foreach (['buyers', 'sales_region'] as $column) {
                $editor->modifyColumnByUnquotedName($column, static function (ColumnEditor $columnEditor): void {
                    $columnEditor->setNotNull(false)->setDefaultValue(null);
                });
            }
        })->create();
    }

    private static function withChargebacks(Schema $schema): Schema
    {
        if (! $schema->hasTable('hive_submission_payment') || ! $schema->hasTable('hive_orders')) {
            return $schema;
        }

        return MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'hive_submission_payment', self::PAYMENT_CHARGEBACK_COLUMNS),
            'hive_orders',
            self::ORDER_CHARGEBACK_COLUMNS,
        );
    }

    private static function withoutFormSupplyKind(Schema $schema): Schema
    {
        return $schema->edit()->modifyTableByUnquotedName('hive_form_payment_settings', static function (TableEditor $editor): void {
            $editor->dropColumnByUnquotedName('supply_kind');
        })->create();
    }

    /**
     * The answers most forms give become the shop's; ties go to consumers at home. A form that gives them follows the
     * shop, one that differs keeps its own.
     */
    private function customersToTheShop(): void
    {
        $common = $this->connection->fetchAssociative(
            'SELECT buyers, sales_region FROM hive_form_payment_settings GROUP BY buyers, sales_region'
            . " ORDER BY COUNT(*) DESC, buyers = 'consumers' DESC, sales_region = 'home_country' DESC LIMIT 1",
        );
        if ($common === false) {
            return;
        }

        if ($this->connection->fetchOne('SELECT COUNT(*) FROM hive_shop_settings') > 0) {
            $this->addSql('UPDATE hive_shop_settings SET buyers = ?, sales_region = ?', [$common['buyers'], $common['sales_region']]);
        } else {
            $common = [
                'buyers' => 'consumers',
                'sales_region' => 'home_country',
            ];
        }

        $this->addSql(
            'UPDATE hive_form_payment_settings SET buyers = NULL, sales_region = NULL WHERE buyers = ? AND sales_region = ?',
            [$common['buyers'], $common['sales_region']],
        );
    }

    private function supplyKindsToPriceFields(): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT fields.uuid, fields.config, settings.supply_kind FROM hive_form_payment_settings settings'
            . ' JOIN hive_steps steps ON steps.form_uuid = settings.form_uuid'
            . ' JOIN hive_step_fields step_fields ON step_fields.step_uuid = steps.uuid'
            . ' JOIN hive_fields fields ON fields.uuid = step_fields.field_uuid'
            . ' WHERE settings.supply_kind <> ?',
            [self::ADMISSION],
        );
        $done = [];
        foreach ($rows as $row) {
            $uuid = (string) $row['uuid'];
            if (isset($done[$uuid])) {
                continue;
            }
            $done[$uuid] = true;
            $config = json_decode((string) $row['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config)) {
                continue;
            }
            $rewritten = self::withSupplyKind($config, (string) $row['supply_kind']);
            if ($rewritten !== $config) {
                $this->addSql('UPDATE hive_fields SET config = ? WHERE uuid = ?', [
                    json_encode($rewritten, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR),
                    $uuid,
                ]);
            }
        }
    }

    private function keptPaymentsToOrders(): void
    {
        $this->addSql(
            'UPDATE hive_orders SET paid_by_payment_id = COALESCE('
            . '(SELECT refunds.payment_id FROM hive_refunds refunds WHERE refunds.order_id = hive_orders.id ORDER BY refunds.sequence LIMIT 1), '
            . '(SELECT payments.id FROM hive_submission_payment payments WHERE payments.submission_uuid = hive_orders.submission_uuid'
            . ' AND payments.status IN (?, ?, ?) ORDER BY payments.paid_at, payments.created_at LIMIT 1))'
            . ' WHERE state IN (?, ?, ?, ?)',
            ['completed', 'refunded', 'charged_back', 'paid', 'partially_refunded', 'refunded', 'charged_back'],
        );
    }

    private function invoicedOrdersOwedTheirInvoice(): void
    {
        $this->addSql(
            'UPDATE hive_orders SET invoice_owed = ? WHERE EXISTS'
            . ' (SELECT 1 FROM hive_invoices invoices WHERE invoices.order_id = hive_orders.id AND invoices.issue_key = ?)',
            [true, 'invoice'],
            [Types::BOOLEAN, Types::STRING],
        );
    }

    private function migrateTo(Schema $from, Schema $to): Schema
    {
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $from, $to) as $sql) {
            $this->addSql($sql);
        }

        return $to;
    }
}
