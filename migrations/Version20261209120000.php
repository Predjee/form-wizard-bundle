<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-988c: the VAT number check. The shop settings say whether customers' VAT numbers are checked in the EU VAT
 * register (off for existing shops); an order keeps how far its VAT number was checked.
 *
 * Guarded by the `check_vat_numbers` column, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 */
final class Version20261209120000 extends AbstractMigration
{
    private const string SHOP = 'fw_shop_settings';

    private const string ORDERS = 'fw_orders';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array SHOP_COLUMNS = [
        'check_vat_numbers' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array ORDER_COLUMNS = [
        'customer_vat_number_check' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'format_only',
            ]],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: the VAT number check in the shop settings and its outcome per order';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::SHOP) || ! $schema->hasTable(self::ORDERS), 'fw_shop_settings or fw_orders does not exist: earlier migrations have not run.');
        $this->skipIf($schema->getTable(self::SHOP)->hasColumn('check_vat_numbers'), 'The VAT number check is already installed.');

        $to = MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, self::SHOP, self::SHOP_COLUMNS),
            self::ORDERS,
            self::ORDER_COLUMNS,
        );
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::SHOP) || ! $schema->getTable(self::SHOP)->hasColumn('check_vat_numbers'), 'The VAT number check is not installed.');

        $to = MigrationSchema::withoutColumns(
            MigrationSchema::withoutColumns($schema, self::SHOP, array_keys(self::SHOP_COLUMNS)),
            self::ORDERS,
            array_keys(self::ORDER_COLUMNS),
        );
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
