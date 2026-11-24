<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-703b2b: submissions get `hold_started_at`, the moment an awaiting submission holds its capacity place from.
 * Capacity counting no longer reads `fw_submission_payment`; existing submissions take their latest payment start.
 */
final class Version20261125000001 extends AbstractMigration
{
    private const string SUBMISSION = 'fw_submission';

    private const string PAYMENT = 'fw_submission_payment';

    private const string COLUMN = 'hold_started_at';

    public function getDescription(): string
    {
        return 'Form wizard: capacity hold start on the submission (FW-703b2b)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($schema->getTable(self::SUBMISSION)->hasColumn(self::COLUMN), 'fw_submission already has hold_started_at.');

        $changed = clone $schema;
        $changed->getTable(self::SUBMISSION)->addColumn(self::COLUMN, Types::DATETIME_IMMUTABLE, [
            'notnull' => false,
        ]);
        $this->addSchemaChange($schema, $changed);

        if ($schema->hasTable(self::PAYMENT)) {
            $this->addSql(\sprintf(
                'UPDATE %1$s SET %3$s = (SELECT MAX(p.started_at) FROM %2$s p WHERE p.submission_uuid = %1$s.uuid)',
                self::SUBMISSION,
                self::PAYMENT,
                self::COLUMN,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(! $schema->getTable(self::SUBMISSION)->hasColumn(self::COLUMN), 'fw_submission has no hold_started_at.');

        $changed = clone $schema;
        $changed->getTable(self::SUBMISSION)->dropColumn(self::COLUMN);
        $this->addSchemaChange($schema, $changed);
    }

    private function addSchemaChange(Schema $from, Schema $to): void
    {
        $diff = $this->sm->createComparator()->compareSchemas($from, $to);
        foreach ($this->platform->getAlterSchemaSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }
}
