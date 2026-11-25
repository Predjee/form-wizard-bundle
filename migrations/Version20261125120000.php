<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-800b: upgrades the v0.4.2 schema to 0.5.0 in one migration.
 *
 * Every step is guarded by what the database already has, so one path serves a v0.4.2 install, a fresh
 * install (after the baseline) and a host that already created part of the 0.5.0 schema itself:
 *
 *  1. rename camelCase columns (v0.4.2 hosts on Doctrine's default naming strategy) to snake_case;
 *  2. add missing columns and tables;
 *  3. move data: payment setup to `fw_form_payment_settings`, payment attempts to `fw_submission_payment`,
 *     submission statuses to the lifecycle statuses, `completed_at`, `return_url`, `hold_started_at`;
 *  4. drop the old payment columns.
 *
 * New columns default existing forms to `published = true` and `include_form_copy_in_admin_mail = true`,
 * which is how v0.4.2 behaved. Each statement goes through addSql() in order, so `--dry-run` and
 * `--write-sql` show the full migration.
 */
final class Version20261125120000 extends AbstractMigration
{
    private const string FORM = 'fw_forms';

    private const string SUBMISSION = 'fw_submission';

    private const string SETTINGS = 'fw_form_payment_settings';

    private const string PAYMENT = 'fw_submission_payment';

    /**
     * v0.4.2 column names under Doctrine's default naming strategy, per table: camelCase => snake_case.
     */
    private const array CAMEL_CASE_COLUMNS = [
        self::FORM => [
            'showSummary' => 'show_summary',
            'showReceipt' => 'show_receipt',
            'submitLabel' => 'submit_label',
            'successTitle' => 'success_title',
            'successText' => 'success_text',
            'successLink' => 'success_link',
            'fromEmail' => 'from_email',
            'fromName' => 'from_name',
            'mailTextAdmin' => 'mail_text_admin',
            'mailTextCustomer' => 'mail_text_customer',
            'disableAdminMails' => 'disable_admin_mails',
            'disableCustomerMails' => 'disable_customer_mails',
            'includeFormCopyInCustomerMail' => 'include_form_copy_in_customer_mail',
            'customerEmailToField' => 'customer_email_to_field',
            'paymentMode' => 'payment_mode',
            'paymentProvider' => 'payment_provider',
            'fixedAmount' => 'fixed_amount',
            'renderVariant' => 'render_variant',
        ],
        'fw_step_fields' => [
            'includeInAdminMail' => 'include_in_admin_mail',
            'includeInCustomerMail' => 'include_in_customer_mail',
            'basePrice' => 'base_price',
        ],
        'fw_steps' => [
            'stepInstruction' => 'step_instruction',
        ],
        self::SUBMISSION => [
            'createdAt' => 'created_at',
            'totalAmountCents' => 'total_amount_cents',
            'paymentReference' => 'payment_reference',
            'returnUrlSigned' => 'return_url_signed',
        ],
    ];

    /**
     * Columns added to the v0.4.2 tables since v0.4.2.
     *
     * @var array<string, array<string, array{0: string, 1: array<string, mixed>}>>
     */
    private const array NEW_COLUMNS = [
        self::FORM => [
            'published' => [
                Types::BOOLEAN, [
                    'default' => true,
                ]],
            'captcha_enabled' => [
                Types::BOOLEAN, [
                    'default' => false,
                ]],
            'retention_months' => [
                Types::INTEGER, [
                    'notnull' => false,
                ]],
            'webhooks' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
            'customer_subject' => [
                Types::STRING, [
                    'length' => 255,
                    'notnull' => false,
                ]],
            'customer_text_blocks' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
            'include_form_copy_in_admin_mail' => [
                Types::BOOLEAN, [
                    'default' => true,
                ]],
            'include_receipt_in_admin_mail' => [
                Types::BOOLEAN, [
                    'default' => false,
                ]],
            'include_receipt_in_customer_mail' => [
                Types::BOOLEAN, [
                    'default' => false,
                ]],
            'status_mails' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
            'mail_branding' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
            'max_registrations' => [
                Types::INTEGER, [
                    'notnull' => false,
                ]],
            'open_until' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'closed_message' => [
                Types::TEXT, [
                    'notnull' => false,
                ]],
            'payment_pending_title' => [
                Types::STRING, [
                    'length' => 255,
                    'notnull' => false,
                ]],
            'payment_pending_text' => [
                Types::TEXT, [
                    'notnull' => false,
                ]],
            'payment_failed_title' => [
                Types::STRING, [
                    'length' => 255,
                    'notnull' => false,
                ]],
            'payment_failed_text' => [
                Types::TEXT, [
                    'notnull' => false,
                ]],
        ],
        'fw_steps' => [
            'conditions' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
        ],
        'fw_step_fields' => [
            'conditions' => [
                Types::JSON, [
                    'notnull' => false,
                ]],
        ],
        self::SUBMISSION => [
            'completed_at' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'return_url' => [
                Types::STRING, [
                    'length' => 2048,
                    'notnull' => false,
                ]],
            'hold_started_at' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'handled_at' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
            'internal_note' => [
                Types::TEXT, [
                    'notnull' => false,
                ]],
        ],
    ];

    /**
     * Tables added since v0.4.2. Index and foreign key names are the ones the ORM mapping generates.
     *
     * @var array<string, array{
     *     columns: array<string, array{0: string, 1: array<string, mixed>}>,
     *     primary: non-empty-list<string>,
     *     unique?: array<string, non-empty-list<string>>,
     *     indexes?: array<string, non-empty-list<string>>,
     *     foreignKeys?: array<string, array{0: string, 1: string, 2: string}>,
     * }>
     */
    private const array NEW_TABLES = [
        'fw_discount_codes' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'code' => [
                    Types::STRING, [
                        'length' => 64,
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
                'max_uses' => [
                    Types::INTEGER, [
                        'notnull' => false,
                    ]],
                'uses' => [
                    Types::INTEGER, [
                        'default' => 0,
                    ]],
                'forms' => [Types::JSON, []],
                'active' => [
                    Types::BOOLEAN, [
                        'default' => true,
                    ]],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
            ],
            'primary' => ['uuid'],
            'unique' => [
                'fw_discount_codes_code' => ['code'],
            ],
        ],
        'fw_webhook_attempts' => [
            'columns' => [
                'id' => [
                    Types::INTEGER, [
                        'autoincrement' => true,
                    ]],
                'attempted_at' => [Types::DATETIME_IMMUTABLE, []],
                'form_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'webhook_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'event' => [
                    Types::STRING, [
                        'length' => 40,
                    ]],
                'url' => [
                    Types::STRING, [
                        'length' => 2048,
                    ]],
                'status_code' => [
                    Types::INTEGER, [
                        'notnull' => false,
                    ]],
                'error' => [
                    Types::STRING, [
                        'length' => 500,
                        'notnull' => false,
                    ]],
                'duration_ms' => [Types::INTEGER, []],
            ],
            'primary' => ['id'],
            'indexes' => [
                'fw_webhook_attempts_form' => ['form_uuid', 'attempted_at'],
            ],
        ],
        self::SETTINGS => [
            'columns' => [
                'form_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'payment_mode' => [
                    Types::STRING, [
                        'length' => 50,
                    ]],
                'payment_provider' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                        'default' => 'EUR',
                    ]],
                'fixed_amount' => [
                    Types::DECIMAL, [
                        'precision' => 10,
                        'scale' => 2,
                        'notnull' => false,
                    ]],
                'discount_codes_enabled' => [
                    Types::BOOLEAN, [
                        'default' => false,
                    ]],
                'show_receipt' => [Types::BOOLEAN, []],
            ],
            'primary' => ['form_uuid'],
            'foreignKeys' => [
                'FK_1F09CD38455E54B1' => ['form_uuid', self::FORM, 'uuid'],
            ],
        ],
        self::PAYMENT => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'amount_cents' => [Types::INTEGER, []],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'provider' => [
                    Types::STRING, [
                        'length' => 50,
                    ]],
                'provider_reference' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'status' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'return_url' => [
                    Types::STRING, [
                        'length' => 2048,
                        'notnull' => false,
                    ]],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
                'started_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'paid_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'refunded_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'indexes' => [
                'fw_submission_payment_reference_idx' => ['provider_reference'],
                'IDX_C191C4B543793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_C191C4B543793BC9' => ['submission_uuid', self::SUBMISSION, 'uuid'],
            ],
        ],
        'fw_sent_notifications' => [
            'columns' => [
                'id' => [
                    Types::INTEGER, [
                        'autoincrement' => true,
                    ]],
                'sent_at' => [Types::DATETIME_IMMUTABLE, []],
                'type' => [
                    Types::STRING, [
                        'length' => 40,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_sent_notification_unique' => ['submission_uuid', 'type'],
            ],
            'indexes' => [
                'IDX_C8EEAB5243793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_C8EEAB5243793BC9' => ['submission_uuid', self::SUBMISSION, 'uuid'],
            ],
        ],
    ];

    /**
     * v0.4.2 payment setup on fw_forms (currency and discount_codes_enabled only exist on hosts that added
     * them before 0.5.0), moved to fw_form_payment_settings.
     */
    private const array OLD_FORM_COLUMNS = ['payment_mode', 'payment_provider', 'currency', 'fixed_amount', 'discount_codes_enabled', 'show_receipt'];

    /**
     * v0.4.2 payment columns on fw_submission (the timestamps only exist on hosts that added them before
     * 0.5.0), moved to fw_submission_payment.
     */
    private const array OLD_SUBMISSION_COLUMNS = ['payment_reference', 'provider', 'return_url_signed', 'payment_started_at', 'paid_at'];

    public function getDescription(): string
    {
        return 'Form wizard: upgrade the v0.4.2 schema to 0.5.0 (payments, payment settings, lifecycle, new settings)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(! $schema->hasTable(self::FORM), 'fw_forms does not exist: the baseline migration Version20260401000000 has not run.');

        $renamed = clone $schema;
        foreach (self::CAMEL_CASE_COLUMNS as $tableName => $columns) {
            $table = $renamed->getTable($tableName);
            foreach ($columns as $camelCase => $snakeCase) {
                if ($table->hasColumn($camelCase) && ! $table->hasColumn($snakeCase)) {
                    $table->renameColumn($camelCase, $snakeCase);
                }
            }
        }
        $this->addSchemaChange($schema, $renamed);

        $forms = $renamed->getTable(self::FORM);
        $submissions = $renamed->getTable(self::SUBMISSION);
        $movesSettings = $forms->hasColumn('payment_mode');
        $movesPayments = $submissions->hasColumn('payment_reference');
        $fillsHoldStart = ! $submissions->hasColumn('hold_started_at');

        $added = clone $renamed;
        foreach (self::NEW_COLUMNS as $tableName => $columns) {
            $table = $added->getTable($tableName);
            foreach ($columns as $name => [$type, $options]) {
                if (! $table->hasColumn($name)) {
                    $table->addColumn($name, $type, $options);
                }
            }
        }
        foreach (self::NEW_TABLES as $tableName => $definition) {
            if (! $added->hasTable($tableName)) {
                self::createTable($added, $tableName, $definition);
            }
        }
        $this->addSchemaChange($renamed, $added);

        if ($movesSettings) {
            $this->moveSettings($forms);
        }
        if ($movesPayments) {
            $this->movePayments($submissions);
        }
        if ($fillsHoldStart) {
            $this->addSql(\sprintf(
                'UPDATE %1$s SET hold_started_at = (SELECT MAX(p.started_at) FROM %2$s p WHERE p.submission_uuid = %1$s.uuid)',
                self::SUBMISSION,
                self::PAYMENT,
            ));
        }

        $dropped = clone $added;
        foreach ([
            self::FORM => self::OLD_FORM_COLUMNS,
            self::SUBMISSION => self::OLD_SUBMISSION_COLUMNS,
        ] as $tableName => $columns) {
            $table = $dropped->getTable($tableName);
            foreach ($columns as $column) {
                if ($table->hasColumn($column)) {
                    $table->dropColumn($column);
                }
            }
        }
        $this->addSchemaChange($added, $dropped);

        $this->skipIf($this->getSql() === [], 'Form wizard schema is already at 0.5.0.');
    }

    /**
     * Payment attempts and settings cannot be folded back into v0.4.2 without losing data; restore a backup.
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The 0.5.0 payment model cannot be folded back into v0.4.2; restore a database backup instead.');
    }

    /**
     * One settings row per form that has none yet.
     */
    private function moveSettings(Table $forms): void
    {
        $this->addSql(\sprintf(
            'INSERT INTO %1$s (form_uuid, payment_mode, payment_provider, currency, fixed_amount, discount_codes_enabled, show_receipt)'
            . ' SELECT uuid, payment_mode, payment_provider, %3$s, fixed_amount, %4$s, %5$s FROM %2$s'
            . ' WHERE uuid NOT IN (SELECT form_uuid FROM %1$s)',
            self::SETTINGS,
            self::FORM,
            $forms->hasColumn('currency') ? 'currency' : "'EUR'",
            $forms->hasColumn('discount_codes_enabled') ? 'discount_codes_enabled' : $this->platform->convertBooleans(false),
            $forms->hasColumn('show_receipt') ? 'show_receipt' : $this->platform->convertBooleans(false),
        ));
    }

    /**
     * One payment row per submission with a payment reference, keeping the old payment status (including
     * "refunded"); then submissions switch to lifecycle statuses.
     */
    private function movePayments(Table $submissions): void
    {
        $old = static fn (string $column): string => $submissions->hasColumn($column) ? $column : 'NULL';

        $this->addSql(\sprintf(
            'INSERT INTO %1$s (id, submission_uuid, amount_cents, currency, provider, provider_reference, status, return_url, created_at, started_at, paid_at, refunded_at)'
            . ' SELECT uuid, uuid, COALESCE(total_amount_cents, 0), currency, %2$s, payment_reference, status, NULL, COALESCE(%3$s, created_at), %4$s, %5$s, NULL'
            . ' FROM %6$s WHERE payment_reference IS NOT NULL AND uuid NOT IN (SELECT submission_uuid FROM %1$s)',
            self::PAYMENT,
            $submissions->hasColumn('provider') ? "COALESCE(provider, 'unknown')" : "'unknown'",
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
        if ($submissions->hasColumn('return_url_signed')) {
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
    }

    /**
     * @param array{
     *     columns: array<string, array{0: string, 1: array<string, mixed>}>,
     *     primary: non-empty-list<string>,
     *     unique?: array<string, non-empty-list<string>>,
     *     indexes?: array<string, non-empty-list<string>>,
     *     foreignKeys?: array<string, array{0: string, 1: string, 2: string}>,
     * } $definition
     */
    private static function createTable(Schema $schema, string $name, array $definition): void
    {
        $table = $schema->createTable($name);
        // Same charset/collation as the existing bundle tables: MySQL rejects a foreign key between string
        // columns that differ, and the server default (e.g. utf8mb4_0900_ai_ci) need not match the host's tables.
        $source = $schema->getTable(self::FORM);
        foreach (['charset', 'collation'] as $option) {
            if ($source->hasOption($option)) {
                $table->addOption($option, $source->getOption($option));
            }
        }
        foreach ($definition['columns'] as $column => [$type, $options]) {
            $table->addColumn($column, $type, $options);
        }
        $table->setPrimaryKey($definition['primary']);
        foreach ($definition['unique'] ?? [] as $index => $columns) {
            $table->addUniqueIndex($columns, $index);
        }
        foreach ($definition['indexes'] ?? [] as $index => $columns) {
            $table->addIndex($columns, $index);
        }
        foreach ($definition['foreignKeys'] ?? [] as $foreignKey => [$column, $foreignTable, $foreignColumn]) {
            $table->addForeignKeyConstraint($foreignTable, [$column], [$foreignColumn], [
                'onDelete' => 'CASCADE',
            ], $foreignKey);
        }
    }

    private function addSchemaChange(Schema $from, Schema $to): void
    {
        $diff = $this->sm->createComparator()->compareSchemas($from, $to);
        foreach ($this->platform->getAlterSchemaSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }
}
