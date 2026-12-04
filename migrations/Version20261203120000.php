<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-957: discount code series. Adds `fw_discount_code_series`, links generated codes to their series and lets a
 * single-use code be held while a payment is open and remember the submission it was used on.
 *
 * Guarded by what the database already has, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261203120000 extends AbstractMigration
{
    private const string CODES = 'fw_discount_codes';

    private const string SERIES = 'fw_discount_code_series';

    /**
     * @var TableSpec
     */
    private const array SERIES_TABLE = [
        'columns' => [
            'uuid' => [
                Types::STRING, [
                    'length' => 36,
                ]],
            'name' => [
                Types::STRING, [
                    'length' => 120,
                ]],
            'type' => [
                Types::STRING, [
                    'length' => 20,
                ]],
            'value' => [Types::INTEGER, []],
            'valid_from' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'valid_until' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'forms' => [Types::JSON, []],
            'active' => [
                Types::BOOLEAN, [
                    'default' => true,
                ]],
            'created_at' => [Types::DATETIME_IMMUTABLE, []],
            'prefix' => [
                Types::STRING, [
                    'length' => 20,
                    'default' => '',
                ]],
            'code_length' => [
                Types::INTEGER, [
                    'default' => 10,
                ]],
        ],
        'primary' => ['uuid'],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array CODE_COLUMNS = [
        'series_uuid' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
        'held_by' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
        'held_until' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
        'used_by' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
    ];

    // Names the ORM mapping generates, so a fresh install and an upgrade end with the same schema.
    private const string SERIES_INDEX = 'IDX_FA8C1D653438D164';

    private const string SERIES_FOREIGN_KEY = 'FK_FA8C1D653438D164';

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: discount code series and holding single-use codes during payment';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::CODES), 'fw_discount_codes does not exist: Version20261125120000 has not run.');
        $codes = $schema->getTable(self::CODES);
        // Guarded on the foreign key, the last step: MySQL does not roll back DDL, so a run that failed halfway
        // leaves the table and columns behind and must still be able to finish.
        $this->skipIf($schema->hasTable(self::SERIES) && $codes->hasForeignKey(self::SERIES_FOREIGN_KEY), 'Discount code series are already installed.');

        $sm = $this->connection->createSchemaManager();
        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        // Same charset and collation as fw_discount_codes, or MySQL rejects the foreign key (error 3780). Taken from
        // that table, not fw_forms: hosts that installed it before v0.5.0-rc.3 have it in the server default collation.
        foreach (['charset', 'collation'] as $option) {
            if ($codes->hasOption($option)) {
                $options[$option] = $codes->getOption($option);
            }
        }

        $to = $schema->hasTable(self::SERIES) ? $schema : MigrationSchema::withTables($schema, [
            self::SERIES => self::SERIES_TABLE,
        ], $options);
        $missing = array_filter(self::CODE_COLUMNS, static fn (string $name): bool => ! $codes->hasColumn($name), \ARRAY_FILTER_USE_KEY);
        if ($missing !== []) {
            $to = MigrationSchema::withColumns($to, self::CODES, $missing);
        }
        $to = MigrationSchema::withKeys($to, self::CODES, $codes->hasIndex(self::SERIES_INDEX) ? [] : [
            self::SERIES_INDEX => ['series_uuid'],
        ], [
            self::SERIES_FOREIGN_KEY => ['series_uuid', self::SERIES, 'uuid', 'CASCADE'],
        ]);

        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::SERIES), 'Discount code series are not installed.');

        $sm = $this->connection->createSchemaManager();
        $withoutKeys = $schema->edit()->modifyTableByUnquotedName(self::CODES, static function (TableEditor $editor): void {
            $editor->dropForeignKeyConstraintByUnquotedName(self::SERIES_FOREIGN_KEY);
            $editor->dropIndexByUnquotedName(self::SERIES_INDEX);
        })->create();
        $to = MigrationSchema::withoutColumns($withoutKeys, self::CODES, array_keys(self::CODE_COLUMNS));
        $to = $to->edit()->dropTableByUnquotedName(self::SERIES)->create();

        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
