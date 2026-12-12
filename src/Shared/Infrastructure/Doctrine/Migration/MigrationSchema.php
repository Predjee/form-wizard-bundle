<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ComparatorConfig;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;

/**
 * Builds the bundle's migration schemas from plain table specs on the DBAL 4.5 editor API, so the migrations
 * declare tables and columns as data instead of repeating builder calls.
 *
 * @phpstan-type ColumnSpec array{0: string, 1: array{length?: int, precision?: int, scale?: int, default?: scalar, notnull?: bool, autoincrement?: bool}}
 * @phpstan-type TableSpec array{
 *     columns: non-empty-array<non-empty-string, ColumnSpec>,
 *     primary: non-empty-list<non-empty-string>,
 *     unique?: array<non-empty-string, non-empty-list<non-empty-string>>,
 *     indexes?: array<non-empty-string, non-empty-list<non-empty-string>>,
 *     foreignKeys?: array<non-empty-string, array{0: non-empty-string, 1: non-empty-string, 2: non-empty-string, 3: 'CASCADE'|'RESTRICT'|'SET NULL'}>,
 * }
 *
 * Not part of the public API and not covered by the BC promise: only the bundle's own migrations use it. Not tagged
 * `@internal`, because those migrations live outside the autoloaded sources and IDEs would flag every use.
 */
final class MigrationSchema
{
    /**
     * @param array<non-empty-string, TableSpec> $tables
     * @param array<string, mixed>               $options table options such as charset and collation
     */
    public static function withTables(Schema $schema, array $tables, array $options): Schema
    {
        $editor = $schema->edit();
        foreach ($tables as $name => $spec) {
            $editor->addTable(self::table($name, $spec, $options));
        }

        return $editor->create();
    }

    /**
     * @param non-empty-string                            $table
     * @param array<non-empty-string, ColumnSpec>         $columns
     */
    public static function withColumns(Schema $schema, string $table, array $columns): Schema
    {
        return self::modify($schema, $table, static function (TableEditor $editor) use ($columns): void {
            foreach ($columns as $name => $spec) {
                $editor->addColumn(self::column($name, $spec));
            }
        });
    }

    /**
     * @param non-empty-string                             $table
     * @param array<non-empty-string, non-empty-string>    $renames old name => new name
     */
    public static function withRenamedColumns(Schema $schema, string $table, array $renames): Schema
    {
        return self::modify($schema, $table, static function (TableEditor $editor) use ($renames): void {
            foreach ($renames as $old => $new) {
                $editor->renameColumnByUnquotedName($old, $new);
            }
        });
    }

    /**
     * Adds indexes and foreign keys to an existing table.
     *
     * @param non-empty-string $table
     * @param array<non-empty-string, non-empty-list<non-empty-string>> $indexes
     * @param array<non-empty-string, array{0: non-empty-string, 1: non-empty-string, 2: non-empty-string, 3: 'CASCADE'|'RESTRICT'|'SET NULL'}> $foreignKeys
     */
    public static function withKeys(Schema $schema, string $table, array $indexes, array $foreignKeys): Schema
    {
        return self::modify($schema, $table, static function (TableEditor $editor) use ($indexes, $foreignKeys): void {
            foreach ($indexes as $index => $columns) {
                $editor->addIndex(Index::editor()->setUnquotedName($index)->setType(IndexType::REGULAR)->setUnquotedColumnNames(...$columns)->create());
            }
            foreach ($foreignKeys as $foreignKey => [$column, $foreignTable, $foreignColumn, $onDelete]) {
                $editor->addForeignKeyConstraint(self::foreignKey($foreignKey, $column, $foreignTable, $foreignColumn, $onDelete));
            }
        });
    }

    /**
     * Adds unique indexes to an existing table.
     *
     * @param non-empty-string $table
     * @param array<non-empty-string, non-empty-list<non-empty-string>> $indexes
     */
    public static function withUniqueKeys(Schema $schema, string $table, array $indexes): Schema
    {
        return self::modify($schema, $table, static function (TableEditor $editor) use ($indexes): void {
            foreach ($indexes as $index => $columns) {
                $editor->addIndex(Index::editor()->setUnquotedName($index)->setType(IndexType::UNIQUE)->setUnquotedColumnNames(...$columns)->create());
            }
        });
    }

    /**
     * @param non-empty-string       $table
     * @param list<non-empty-string> $columns
     */
    public static function withoutColumns(Schema $schema, string $table, array $columns): Schema
    {
        return self::modify($schema, $table, static function (TableEditor $editor) use ($columns): void {
            foreach ($columns as $column) {
                $editor->dropColumnByUnquotedName($column);
            }
        });
    }

    /**
     * SQL that turns $from into $to. Index modification reporting is off, as DBAL 4.5 deprecates it.
     *
     * @param AbstractSchemaManager<AbstractPlatform> $schemaManager
     *
     * @return list<string>
     */
    public static function diffSql(AbstractSchemaManager $schemaManager, AbstractPlatform $platform, Schema $from, Schema $to): array
    {
        $comparator = $schemaManager->createComparator(new ComparatorConfig()->withReportModifiedIndexes(false));

        return $platform->getAlterSchemaSQL($comparator->compareSchemas($from, $to));
    }

    /**
     * @param non-empty-string        $table
     * @param callable(TableEditor): void $modification
     */
    private static function modify(Schema $schema, string $table, callable $modification): Schema
    {
        return $schema->edit()->modifyTableByUnquotedName($table, $modification)->create();
    }

    /**
     * @param non-empty-string     $name
     * @param TableSpec            $spec
     * @param array<string, mixed> $options
     */
    private static function table(string $name, array $spec, array $options): Table
    {
        $editor = Table::editor()
            ->setUnquotedName($name)
            ->setOptions($options)
            ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$spec['primary'])->create());
        foreach ($spec['columns'] as $column => $columnSpec) {
            $editor->addColumn(self::column($column, $columnSpec));
        }
        foreach ([
            'unique' => IndexType::UNIQUE,
            'indexes' => IndexType::REGULAR,
        ] as $key => $type) {
            foreach ($spec[$key] ?? [] as $index => $columns) {
                $editor->addIndex(Index::editor()->setUnquotedName($index)->setType($type)->setUnquotedColumnNames(...$columns));
            }
        }
        foreach ($spec['foreignKeys'] ?? [] as $foreignKey => [$column, $foreignTable, $foreignColumn, $onDelete]) {
            $editor->addForeignKeyConstraint(self::foreignKey($foreignKey, $column, $foreignTable, $foreignColumn, $onDelete));
        }

        return $editor->create();
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     * @param non-empty-string $foreignTable
     * @param non-empty-string $foreignColumn
     * @param 'CASCADE'|'RESTRICT'|'SET NULL' $onDelete
     */
    private static function foreignKey(string $name, string $column, string $foreignTable, string $foreignColumn, string $onDelete): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames($column)
            ->setUnquotedReferencedTableName($foreignTable)
            ->setUnquotedReferencedColumnNames($foreignColumn)
            ->setOnDeleteAction(ReferentialAction::from($onDelete))
            ->create();
    }

    /**
     * @param non-empty-string $name
     * @param ColumnSpec       $spec
     */
    private static function column(string $name, array $spec): Column
    {
        [$type, $options] = $spec;
        $editor = Column::editor()
            ->setUnquotedName($name)
            ->setTypeName($type)
            ->setNotNull($options['notnull'] ?? true)
            ->setAutoincrement($options['autoincrement'] ?? false);
        if (isset($options['length'])) {
            $editor->setLength($options['length']);
        }
        if (isset($options['precision'])) {
            $editor->setPrecision($options['precision']);
        }
        if (isset($options['scale'])) {
            $editor->setScale($options['scale']);
        }
        if (\array_key_exists('default', $options)) {
            $editor->setDefaultValue($options['default']);
        }

        return $editor->create();
    }
}
