<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-988b: who buys and where. A paying form answers "Who buys?" and "Where are your customers?"; existing forms keep
 * selling to consumers in the seller's own country. An order keeps the customer's tax profile its VAT was decided on.
 *
 * Guarded by the `buyers` column, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 */
final class Version20261208120000 extends AbstractMigration
{
    private const string SETTINGS = 'fw_form_payment_settings';

    private const string ORDERS = 'fw_orders';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array SETTINGS_COLUMNS = [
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
    private const array ORDER_COLUMNS = [
        'customer_country' => [
            Types::STRING, [
                'length' => 2,
                'notnull' => false,
            ]],
        'customer_business' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
        'customer_company_name' => [
            Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]],
        'customer_vat_number' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: who buys and where per paying form, and the customer tax profile per order';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::SETTINGS) || ! $schema->hasTable(self::ORDERS), 'fw_form_payment_settings or fw_orders does not exist: earlier migrations have not run.');
        $this->skipIf($schema->getTable(self::SETTINGS)->hasColumn('buyers'), 'Who buys and where is already installed.');

        $to = MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, self::SETTINGS, self::SETTINGS_COLUMNS),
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
        $this->skipIf(! $schema->hasTable(self::SETTINGS) || ! $schema->getTable(self::SETTINGS)->hasColumn('buyers'), 'Who buys and where is not installed.');

        $to = MigrationSchema::withoutColumns(
            MigrationSchema::withoutColumns($schema, self::SETTINGS, array_keys(self::SETTINGS_COLUMNS)),
            self::ORDERS,
            array_keys(self::ORDER_COLUMNS),
        );
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
