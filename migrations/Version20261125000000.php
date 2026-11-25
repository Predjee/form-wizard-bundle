<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-703b2a: moves the payment setup from `fw_forms` to `fw_form_payment_settings`, owned by the Commerce context
 * (see UPGRADE.md, 0.7.0). Every form gets a row, so existing forms keep their setup.
 */
final class Version20261125000000 extends AbstractMigration
{
    private const string FORM = 'fw_forms';

    private const string SETTINGS = 'fw_form_payment_settings';

    private const array COLUMNS = ['payment_mode', 'payment_provider', 'currency', 'fixed_amount', 'discount_codes_enabled', 'show_receipt'];

    public function getDescription(): string
    {
        return 'Form wizard: payment settings in their own table (FW-703b2a)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($schema->hasTable(self::SETTINGS), 'Table fw_form_payment_settings already exists.');
        $this->abortIf(! $schema->getTable(self::FORM)->hasColumn('payment_mode'), 'fw_forms has no payment_mode column (renamed by a naming strategy other than underscore_number_aware?).');

        $created = clone $schema;
        $this->createSettingsTable($created);
        $this->addSchemaChange($schema, $created);

        $columns = implode(', ', self::COLUMNS);
        $this->addSql(\sprintf('INSERT INTO %s (form_uuid, %s) SELECT uuid, %s FROM %s', self::SETTINGS, $columns, $columns, self::FORM));

        $dropped = clone $created;
        foreach (self::COLUMNS as $column) {
            $dropped->getTable(self::FORM)->dropColumn($column);
        }
        $this->addSchemaChange($created, $dropped);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::SETTINGS), 'Table fw_form_payment_settings does not exist.');

        $restored = clone $schema;
        $this->addSettingsColumns($restored->getTable(self::FORM));
        $this->addSchemaChange($schema, $restored);

        $this->addSql(\sprintf(
            'UPDATE %1$s SET %2$s',
            self::FORM,
            implode(', ', array_map(
                static fn (string $column): string => \sprintf('%1$s = COALESCE((SELECT s.%1$s FROM %2$s s WHERE s.form_uuid = %3$s.uuid), %1$s)', $column, self::SETTINGS, self::FORM),
                self::COLUMNS,
            )),
        ));

        $dropped = clone $restored;
        $dropped->dropTable(self::SETTINGS);
        $this->addSchemaChange($restored, $dropped);
    }

    private function createSettingsTable(Schema $schema): void
    {
        $table = $schema->createTable(self::SETTINGS);
        // Same charset/collation as fw_forms: MySQL rejects a foreign key between string columns that differ.
        $form = $schema->getTable(self::FORM);
        foreach (['charset', 'collation'] as $option) {
            if ($form->hasOption($option)) {
                $table->addOption($option, $form->getOption($option));
            }
        }
        $table->addColumn('form_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $this->addSettingsColumns($table);
        // The mapping has no default for these two; only down() needs them, to fill existing forms.
        $table->getColumn('payment_mode')->setDefault(null);
        $table->getColumn('show_receipt')->setDefault(null);
        $table->setPrimaryKey(['form_uuid']);
        $table->addForeignKeyConstraint(self::FORM, ['form_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
        ]);
    }

    /**
     * Matches the PaymentSettings embeddable.
     */
    private function addSettingsColumns(Table $table): void
    {
        $table->addColumn('payment_mode', Types::STRING, [
            'length' => 50,
            'default' => 'none',
        ]);
        $table->addColumn('payment_provider', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('currency', Types::STRING, [
            'length' => 3,
            'default' => 'EUR',
        ]);
        $table->addColumn('fixed_amount', Types::DECIMAL, [
            'precision' => 10,
            'scale' => 2,
            'notnull' => false,
        ]);
        $table->addColumn('discount_codes_enabled', Types::BOOLEAN, [
            'default' => false,
        ]);
        $table->addColumn('show_receipt', Types::BOOLEAN, [
            'default' => false,
        ]);
    }

    private function addSchemaChange(Schema $from, Schema $to): void
    {
        $diff = $this->sm->createComparator()->compareSchemas($from, $to);
        foreach ($this->platform->getAlterSchemaSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }
}
