<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-987a: `fw_shop_settings`, the one record with the seller's business details, VAT status and invoice number
 * format (ADR 021). Without a record the seller stays the Dutch seller charging VAT the bundle assumed before.
 *
 * Guarded by the table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261207120000 extends AbstractMigration
{
    private const string TABLE = 'fw_shop_settings';

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::TABLE => [
            'columns' => [
                'id' => [Types::INTEGER, []],
                'company_name' => [
                    Types::STRING, [
                        'length' => 120,
                        'notnull' => false,
                    ]],
                'address' => [
                    Types::STRING, [
                        'length' => 160,
                        'notnull' => false,
                    ]],
                'postal_code' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'city' => [
                    Types::STRING, [
                        'length' => 80,
                        'notnull' => false,
                    ]],
                'country' => [
                    Types::STRING, [
                        'length' => 2,
                    ]],
                'vat_number' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'chamber_of_commerce_number' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'iban' => [
                    Types::STRING, [
                        'length' => 34,
                        'notnull' => false,
                    ]],
                'invoice_email' => [
                    Types::STRING, [
                        'length' => 180,
                        'notnull' => false,
                    ]],
                'payment_term_days' => [Types::INTEGER, []],
                'charges_vat' => [Types::BOOLEAN, []],
                'invoice_prefix' => [
                    Types::STRING, [
                        'length' => 12,
                    ]],
                'invoice_number_with_year' => [Types::BOOLEAN, []],
                'invoice_number_digits' => [Types::INTEGER, []],
                'updated_at' => [Types::DATETIME_IMMUTABLE, []],
            ],
            'primary' => ['id'],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: shop settings with business details, VAT status and invoice number format';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable('fw_tax_rates'), 'fw_tax_rates does not exist: Version20261206120000 has not run.');
        $this->skipIf($schema->hasTable(self::TABLE), 'Shop settings are already installed.');

        $sm = $this->connection->createSchemaManager();
        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        $rates = $schema->getTable('fw_tax_rates');
        foreach (['charset', 'collation'] as $option) {
            if ($rates->hasOption($option)) {
                $options[$option] = $rates->getOption($option);
            }
        }

        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, MigrationSchema::withTables($schema, self::TABLES, $options)) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::TABLE), 'Shop settings are not installed.');

        $sm = $this->connection->createSchemaManager();
        $to = $schema->edit()->dropTableByUnquotedName(self::TABLE)->create();
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
