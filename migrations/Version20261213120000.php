<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-992a: form kinds. Every form gets a kind, existing ones the bundle's own `form` through the column default, and a
 * step can be one a kind requires.
 *
 * Guarded by the `fw_forms.kind` column, so running it again, or on a host that added the schema itself, is skipped.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 */
final class Version20261213120000 extends AbstractMigration
{
    private const string FORMS = 'fw_forms';

    private const string STEPS = 'fw_steps';

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array FORM_COLUMNS = [
        'kind' => [
            Types::STRING, [
                'length' => 64,
                'default' => 'form',
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array STEP_COLUMNS = [
        'kind_step' => [
            Types::STRING, [
                'length' => 64,
                'notnull' => false,
            ]],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: form kinds and the steps a kind requires';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::FORMS) || ! $schema->hasTable(self::STEPS), 'fw_forms or fw_steps does not exist: earlier migrations have not run.');
        $this->skipIf($schema->getTable(self::FORMS)->hasColumn('kind'), 'Form kinds are already installed.');

        $to = MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, self::FORMS, self::FORM_COLUMNS),
            self::STEPS,
            self::STEP_COLUMNS,
        );
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->getTable(self::FORMS)->hasColumn('kind'), 'Form kinds are not installed.');

        $to = MigrationSchema::withoutColumns(
            MigrationSchema::withoutColumns($schema, self::FORMS, array_keys(self::FORM_COLUMNS)),
            self::STEPS,
            array_keys(self::STEP_COLUMNS),
        );
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $schema, $to) as $sql) {
            $this->addSql($sql);
        }
    }
}
