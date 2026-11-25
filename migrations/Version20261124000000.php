<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-701: moves payment data from `fw_submission` to one `fw_submission_payment` row per attempt and switches
 * `fw_submission.status` from payment statuses to submission statuses (see UPGRADE.md, 0.7.0).
 *
 * Every statement goes through addSql() in order (add columns, copy data, drop columns), so `--dry-run` and
 * `--write-sql` show the full migration. Columns a host never created (older schemas) are skipped.
 */
final class Version20261124000000 extends AbstractMigration
{
    private const string SUBMISSION = 'fw_submission';

    private const string PAYMENT = 'fw_submission_payment';

    /**
     * Old payment columns on fw_submission, dropped by up() and restored by down().
     */
    private const array OLD_COLUMNS = ['payment_reference', 'provider', 'return_url_signed', 'payment_started_at', 'paid_at'];

    public function getDescription(): string
    {
        return 'Form wizard: separate submission lifecycle from payment attempts (FW-701)';
    }

    public function up(Schema $schema): void
    {
        $submissions = $schema->getTable(self::SUBMISSION);
        $has = static fn (string $column): bool => $submissions->hasColumn($column);
        $old = static fn (string $column): string => $has($column) ? $column : 'NULL';

        $this->abortIf($schema->hasTable(self::PAYMENT), 'Table fw_submission_payment already exists.');
        $this->abortIf(! $has('payment_reference') || ! $has('status'), 'fw_submission has no payment_reference/status columns (renamed by a naming strategy other than underscore_number_aware?).');

        $added = clone $schema;
        $table = $added->getTable(self::SUBMISSION);
        $table->addColumn('completed_at', Types::DATETIME_IMMUTABLE, [
            'notnull' => false,
        ]);
        $table->addColumn('return_url', Types::STRING, [
            'length' => 2048,
            'notnull' => false,
        ]);
        $this->createPaymentTable($added);
        $this->addSchemaChange($schema, $added);

        // Payment rows first: they keep the old payment status, including "refunded".
        $this->addSql(\sprintf(
            'INSERT INTO %s (id, submission_uuid, amount_cents, currency, provider, provider_reference, status, return_url, created_at, started_at, paid_at, refunded_at)'
            . ' SELECT uuid, uuid, COALESCE(total_amount_cents, 0), currency, %s, payment_reference, status, NULL, COALESCE(%s, created_at), %s, %s, NULL'
            . ' FROM %s WHERE payment_reference IS NOT NULL',
            self::PAYMENT,
            $has('provider') ? "COALESCE(provider, 'unknown')" : "'unknown'",
            $old('payment_started_at'),
            $old('payment_started_at'),
            $old('paid_at'),
            self::SUBMISSION,
        ));
        $this->addSql(\sprintf(
            "UPDATE %s SET completed_at = COALESCE(%s, created_at) WHERE status IN ('completed', 'refunded')",
            self::SUBMISSION,
            $old('paid_at'),
        ));
        if ($has('return_url_signed')) {
            $this->addSql(\sprintf('UPDATE %s SET return_url = return_url_signed', self::SUBMISSION));
        }
        $this->addSql(\sprintf(
            'UPDATE %s SET status = CASE'
            . " WHEN status IN ('completed', 'refunded') THEN 'completed'"
            . " WHEN status IN ('open', 'pending') AND COALESCE(total_amount_cents, 0) > 0 THEN 'awaiting_payment'"
            . " WHEN status IN ('open', 'pending') THEN 'submitted'"
            . " WHEN status IN ('failed', 'expired') THEN 'awaiting_payment'"
            . " WHEN status = 'cancelled' THEN 'cancelled'"
            . ' ELSE status END',
            self::SUBMISSION,
        ));

        $dropped = clone $added;
        foreach (self::OLD_COLUMNS as $column) {
            if ($has($column)) {
                $dropped->getTable(self::SUBMISSION)->dropColumn($column);
            }
        }
        $this->addSchemaChange($added, $dropped);
    }

    /**
     * Restores the old columns from the latest payment per submission. Earlier attempts are lost.
     */
    public function down(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::PAYMENT), 'Table fw_submission_payment does not exist.');

        $restored = clone $schema;
        $table = $restored->getTable(self::SUBMISSION);
        $table->addColumn('payment_reference', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('provider', Types::STRING, [
            'length' => 50,
            'notnull' => false,
        ]);
        $table->addColumn('return_url_signed', Types::STRING, [
            'length' => 2048,
            'notnull' => false,
        ]);
        $table->addColumn('payment_started_at', Types::DATETIME_IMMUTABLE, [
            'notnull' => false,
        ]);
        $table->addColumn('paid_at', Types::DATETIME_IMMUTABLE, [
            'notnull' => false,
        ]);
        $this->addSchemaChange($schema, $restored);

        $latest = static fn (string $column): string => \sprintf(
            '(SELECT p.%s FROM %s p WHERE p.submission_uuid = %s.uuid ORDER BY p.created_at DESC, p.id DESC LIMIT 1)',
            $column,
            self::PAYMENT,
            self::SUBMISSION,
        );
        $this->addSql(\sprintf(
            'UPDATE %s SET payment_reference = %s, provider = %s, payment_started_at = %s, paid_at = %s, return_url_signed = return_url',
            self::SUBMISSION,
            $latest('provider_reference'),
            $latest('provider'),
            $latest('started_at'),
            $latest('paid_at'),
        ));
        $this->addSql(\sprintf(
            'UPDATE %1$s SET status = CASE'
            . " WHEN status = 'completed' AND %2\$s IN ('completed', 'refunded') THEN %2\$s"
            . " WHEN status = 'completed' THEN 'completed'"
            . " WHEN status = 'cancelled' THEN 'cancelled'"
            . " WHEN status = 'awaiting_payment' THEN COALESCE(%2\$s, 'pending')"
            . " ELSE 'pending' END",
            self::SUBMISSION,
            $latest('status'),
        ));

        $dropped = clone $restored;
        $dropped->dropTable(self::PAYMENT);
        $dropped->getTable(self::SUBMISSION)->dropColumn('completed_at')->dropColumn('return_url');
        $this->addSchemaChange($restored, $dropped);
    }

    private function createPaymentTable(Schema $schema): void
    {
        $table = $schema->createTable(self::PAYMENT);
        // Same charset/collation as fw_submission: MySQL rejects a foreign key between string columns that differ,
        // and the server default (e.g. utf8mb4_0900_ai_ci) need not match the host's existing tables.
        $submission = $schema->getTable(self::SUBMISSION);
        foreach (['charset', 'collation'] as $option) {
            if ($submission->hasOption($option)) {
                $table->addOption($option, $submission->getOption($option));
            }
        }
        $table->addColumn('id', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('submission_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('amount_cents', Types::INTEGER);
        $table->addColumn('currency', Types::STRING, [
            'length' => 3,
        ]);
        $table->addColumn('provider', Types::STRING, [
            'length' => 50,
        ]);
        $table->addColumn('provider_reference', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('status', Types::STRING, [
            'length' => 20,
        ]);
        $table->addColumn('return_url', Types::STRING, [
            'length' => 2048,
            'notnull' => false,
        ]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        foreach (['started_at', 'paid_at', 'refunded_at'] as $column) {
            $table->addColumn($column, Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]);
        }
        $table->setPrimaryKey(['id']);
        $table->addIndex(['provider_reference'], 'fw_submission_payment_reference_idx');
        // Unnamed, so the generated names match what the ORM mapping produces.
        $table->addIndex(['submission_uuid']);
        $table->addForeignKeyConstraint(self::SUBMISSION, ['submission_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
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
