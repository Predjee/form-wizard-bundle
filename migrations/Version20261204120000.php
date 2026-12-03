<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-961: a two-phase sent-mail log. A notification is claimed (`claimed_at`) before sending and gets `sent_at` after,
 * so a claim a crashed worker left behind is visible and can be retried. The admin mail of a submission gets its own
 * `admin_notification` entry next to the customer `confirmation`; existing confirmations covered both mails.
 *
 * Guarded by the `claimed_at` column, so running it again, or on a host that added the schema itself, is skipped.
 */
final class Version20261204120000 extends AbstractMigration
{
    private const string TABLE = 'fw_sent_notifications';

    private const string CLAIMED_AT = 'claimed_at';

    private const string SENT_AT = 'sent_at';

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: claim notifications before sending and log the admin mail on its own';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::TABLE), 'fw_sent_notifications does not exist: Version20261125120000 has not run.');
        $this->skipIf($schema->getTable(self::TABLE)->hasColumn(self::CLAIMED_AT), 'The two-phase sent-mail log is already installed.');

        $sm = $this->connection->createSchemaManager();
        $withClaim = MigrationSchema::withColumns($schema, self::TABLE, [
            self::CLAIMED_AT => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
        ]);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $withClaim) as $sql) {
            $this->addSql($sql);
        }

        $this->addSql(\sprintf('UPDATE %s SET %s = %s', self::TABLE, self::CLAIMED_AT, self::SENT_AT));
        $this->addSql(\sprintf(
            "INSERT INTO %1\$s (submission_uuid, type, %2\$s, %3\$s) SELECT submission_uuid, 'admin_notification', %2\$s, %3\$s FROM %1\$s WHERE type = 'confirmation'",
            self::TABLE,
            self::CLAIMED_AT,
            self::SENT_AT,
        ));

        $twoPhase = self::withNotNull($withClaim, [
            self::CLAIMED_AT => true,
            self::SENT_AT => false,
        ]);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $withClaim, $twoPhase) as $sql) {
            $this->addSql($sql);
        }
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::TABLE) || ! $schema->getTable(self::TABLE)->hasColumn(self::CLAIMED_AT), 'The two-phase sent-mail log is not installed.');

        $this->addSql(\sprintf("DELETE FROM %s WHERE type = 'admin_notification' OR %s IS NULL", self::TABLE, self::SENT_AT));

        $sm = $this->connection->createSchemaManager();
        $sentOnly = MigrationSchema::withoutColumns(self::withNotNull($schema, [
            self::SENT_AT => true,
        ]), self::TABLE, [self::CLAIMED_AT]);
        foreach (MigrationSchema::diffSql($sm, $this->platform, $schema, $sentOnly) as $sql) {
            $this->addSql($sql);
        }
    }

    /**
     * @param array<non-empty-string, bool> $columns
     */
    private static function withNotNull(Schema $schema, array $columns): Schema
    {
        return $schema->edit()->modifyTableByUnquotedName(self::TABLE, static function (TableEditor $editor) use ($columns): void {
            foreach ($columns as $column => $notNull) {
                $editor->modifyColumnByUnquotedName($column, static function (ColumnEditor $columnEditor) use ($notNull): void {
                    $columnEditor->setNotNull($notNull);
                });
            }
        })->create();
    }
}
