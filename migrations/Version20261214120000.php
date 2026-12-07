<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-992c: order line sources. An order line keeps the item it reserves, so a new payment attempt reserves the same
 * items as the order that was placed.
 *
 * Guarded by the `fw_order_lines.item_reference` column, so running it again, or on a host that added the schema
 * itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 */
final class Version20261214120000 extends AbstractMigration
{
    private const string LINES = 'fw_order_lines';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array LINE_COLUMNS = [
        'item_reference' => [
            Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: the item an order line reserves';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::LINES), 'fw_order_lines does not exist: earlier migrations have not run.');
        $this->skipIf($schema->getTable(self::LINES)->hasColumn('item_reference'), 'Order line items are already installed.');

        $to = MigrationSchema::withColumns($schema, self::LINES, self::LINE_COLUMNS);
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->getTable(self::LINES)->hasColumn('item_reference'), 'Order line items are not installed.');

        $to = MigrationSchema::withoutColumns($schema, self::LINES, array_keys(self::LINE_COLUMNS));
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
