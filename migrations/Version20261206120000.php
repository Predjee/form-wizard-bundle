<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-984: tax categories and a tax decision per order line (ADR 019, ADR 021).
 * - `fw_order_lines.tax_rate` (`21`, `9`, `0`, `exempt`) becomes the decision columns; existing lines were Dutch
 *   and domestic, so they get `NL` and `domestic` (or `exempt`).
 * - `fw_tax_rates` holds the rates administrators add.
 * - Price fields' `vatRate` setting changes from `21`/`9`/`0` to `standard`/`reduced`/`zero`, also on fields inside
 *   a repeatable group. The bundle still reads the old values until 2.0.
 *
 * Guarded by the `fw_tax_rates` table, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261206120000 extends AbstractMigration
{
    /**
     * PHP turns the numeric keys into integers; rewriteVatRates() compares them as strings.
     *
     * @var array<array-key, string>
     */
    public const array CATEGORIES = [
        '21' => 'standard',
        '9' => 'reduced',
        '0' => 'zero',
    ];

    private const string LINES = 'fw_order_lines';

    private const string RATES = 'fw_tax_rates';

    /**
     * @var array<array-key, string>
     */
    private const array LEGACY_VALUES = [
        'standard' => '21',
        'reduced' => '9',
        'zero' => '0',
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        self::RATES => [
            'columns' => [
                'id' => [
                    Types::INTEGER, [
                        'autoincrement' => true,
                    ]],
                'country' => [
                    Types::STRING, [
                        'length' => 2,
                    ]],
                'category' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'rate_basis_points' => [Types::INTEGER, []],
                'valid_from' => [Types::DATE_IMMUTABLE, []],
                'created_by' => [
                    Types::INTEGER, [
                        'notnull' => false,
                    ]],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
            ],
            'primary' => ['id'],
            'indexes' => [
                'IDX_FW_TAX_RATES_LOOKUP' => ['country', 'category'],
            ],
        ],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: tax categories, administrator tax rates and a tax decision per order line';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::LINES), 'fw_order_lines does not exist: Version20261205120000 has not run.');
        $this->skipIf($schema->hasTable(self::RATES), 'Tax decisions are already installed.');

        $sm = $this->connection->createSchemaManager();
        $withDecision = MigrationSchema::withColumns($schema, self::LINES, [
            'tax_category' => [
                Types::STRING, [
                    'length' => 20,
                    'notnull' => false,
                ]],
            'tax_rate_basis_points' => [
                Types::INTEGER, [
                    'notnull' => false,
                ]],
            'tax_country' => [
                Types::STRING, [
                    'length' => 2,
                    'notnull' => false,
                ]],
            'tax_scheme' => [
                Types::STRING, [
                    'length' => 20,
                    'notnull' => false,
                ]],
        ]);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $withDecision) as $sql) {
            $this->addSql($sql);
        }

        $this->addSql(<<<'SQL'
            UPDATE fw_order_lines SET
                tax_category = CASE tax_rate WHEN '21' THEN 'standard' WHEN '9' THEN 'reduced' WHEN '0' THEN 'zero' ELSE 'exempt' END,
                tax_rate_basis_points = CASE tax_rate WHEN '21' THEN 2100 WHEN '9' THEN 900 ELSE 0 END,
                tax_country = 'NL',
                tax_scheme = CASE tax_rate WHEN 'exempt' THEN 'exempt' ELSE 'domestic' END
            WHERE tax_rate IS NOT NULL
            SQL);

        $options = $sm->createSchemaConfig()->getDefaultTableOptions();
        $lines = $schema->getTable(self::LINES);
        foreach (['charset', 'collation'] as $option) {
            if ($lines->hasOption($option)) {
                $options[$option] = $lines->getOption($option);
            }
        }
        $to = MigrationSchema::withTables(MigrationSchema::withoutColumns($withDecision, self::LINES, ['tax_rate']), self::TABLES, $options);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $withDecision, $to) as $sql) {
            $this->addSql($sql);
        }

        $this->rewriteFieldConfigs(self::CATEGORIES);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::RATES), 'Tax decisions are not installed.');

        $sm = $this->connection->createSchemaManager();
        $withRate = MigrationSchema::withColumns($schema, self::LINES, [
            'tax_rate' => [
                Types::STRING, [
                    'length' => 10,
                    'notnull' => false,
                ]],
        ]);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $withRate) as $sql) {
            $this->addSql($sql);
        }

        // Rates other than the Dutch 21% and 9% did not exist in 0.5; such lines keep no rate.
        $this->addSql(<<<'SQL'
            UPDATE fw_order_lines SET tax_rate = CASE
                WHEN tax_scheme = 'exempt' THEN 'exempt'
                WHEN tax_rate_basis_points = 2100 THEN '21'
                WHEN tax_rate_basis_points = 900 THEN '9'
                WHEN tax_rate_basis_points = 0 THEN '0'
                ELSE NULL END
            WHERE tax_category IS NOT NULL
            SQL);

        $to = MigrationSchema::withoutColumns($withRate, self::LINES, ['tax_category', 'tax_rate_basis_points', 'tax_country', 'tax_scheme'])
            ->edit()
            ->dropTableByUnquotedName(self::RATES)
            ->create();
        foreach (MigrationSchema::diffSql($sm, $this->platform, $withRate, $to) as $sql) {
            $this->addSql($sql);
        }

        $this->rewriteFieldConfigs(self::LEGACY_VALUES);
    }

    /**
     * Replaces `vatRate` values anywhere in a field configuration, including the fields of a repeatable group.
     *
     * @param array<mixed>             $config
     * @param array<array-key, string> $map
     * @return array<mixed>
     */
    public static function rewriteVatRates(array $config, array $map): array
    {
        foreach ($config as $key => $value) {
            if ($key === 'vatRate' && (\is_string($value) || \is_int($value)) && isset($map[(string) $value])) {
                $config[$key] = $map[(string) $value];
            } elseif (\is_array($value)) {
                $config[$key] = self::rewriteVatRates($value, $map);
            }
        }

        return $config;
    }

    /**
     * @param array<array-key, string> $map
     */
    private function rewriteFieldConfigs(array $map): void
    {
        $rows = $this->connection->fetchAllAssociative("SELECT uuid, config FROM fw_fields WHERE config LIKE '%vatRate%'");
        foreach ($rows as $row) {
            $config = json_decode((string) $row['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config)) {
                continue;
            }
            $rewritten = self::rewriteVatRates($config, $map);
            if ($rewritten !== $config) {
                $this->addSql('UPDATE fw_fields SET config = ? WHERE uuid = ?', [
                    json_encode($rewritten, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR),
                    $row['uuid'],
                ]);
            }
        }
    }
}
