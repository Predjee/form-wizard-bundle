<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-800a: baseline, the v0.4.2 schema. Creates the bundle tables on a fresh database, so the later bundle
 * migrations always find a known starting point. Hosts that already have `fw_forms` (installed with 0.4.x via
 * `migrations:diff`) skip it; Doctrine still records it as executed.
 *
 * Generated from the v0.4.2 entity mappings with the underscore naming strategy, index and foreign key names
 * included, so the result is identical to what a v0.4.2 host got from `migrations:diff`.
 */
final class Version20260401000000 extends AbstractMigration
{
    private const string FORM = 'fw_forms';

    public function getDescription(): string
    {
        return 'Form wizard: baseline schema of v0.4.2 (fresh installs only)';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf($schema->hasTable(self::FORM), 'fw_forms already exists: database predates the bundle migrations.');

        $target = clone $schema;
        self::forms($target);
        self::fields($target);
        self::steps($target);
        self::stepFields($target);
        self::submissions($target);

        $diff = $this->sm->createComparator()->compareSchemas($schema, $target);
        foreach ($this->platform->getAlterSchemaSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }

    /**
     * Dropping the baseline would drop every form and submission; roll back by restoring a backup instead.
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The baseline drops all form wizard data; restore a database backup instead.');
    }

    private static function forms(Schema $schema): void
    {
        $table = $schema->createTable(self::FORM);
        $table->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('title', Types::STRING, [
            'length' => 255,
        ]);
        $table->addColumn('enabled', Types::BOOLEAN);
        $table->addColumn('show_summary', Types::BOOLEAN);
        $table->addColumn('show_receipt', Types::BOOLEAN);
        $table->addColumn('submit_label', Types::STRING, [
            'length' => 150,
            'notnull' => false,
        ]);
        $table->addColumn('success_title', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('success_text', Types::TEXT, [
            'notnull' => false,
        ]);
        $table->addColumn('success_link', Types::JSON, [
            'notnull' => false,
        ]);
        $table->addColumn('subject', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('from_email', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('from_name', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('mail_text_admin', Types::TEXT, [
            'notnull' => false,
        ]);
        $table->addColumn('mail_text_customer', Types::TEXT, [
            'notnull' => false,
        ]);
        $table->addColumn('disable_admin_mails', Types::BOOLEAN);
        $table->addColumn('disable_customer_mails', Types::BOOLEAN);
        $table->addColumn('include_form_copy_in_customer_mail', Types::BOOLEAN);
        $table->addColumn('receivers', Types::JSON, [
            'notnull' => false,
        ]);
        $table->addColumn('customer_email_to_field', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('payment_mode', Types::STRING, [
            'length' => 50,
        ]);
        $table->addColumn('payment_provider', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $table->addColumn('fixed_amount', Types::DECIMAL, [
            'notnull' => false,
            'precision' => 10,
            'scale' => 2,
        ]);
        $table->addColumn('revision', Types::INTEGER);
        $table->addColumn('render_variant', Types::STRING, [
            'length' => 50,
        ]);
        $table->setPrimaryKey(['uuid']);
    }

    private static function fields(Schema $schema): void
    {
        $table = $schema->createTable('fw_fields');
        $table->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('name', Types::STRING, [
            'length' => 255,
        ]);
        $table->addColumn('label', Types::STRING, [
            'length' => 255,
        ]);
        $table->addColumn('type', Types::STRING, [
            'length' => 64,
        ]);
        $table->addColumn('config', Types::JSON);
        $table->setPrimaryKey(['uuid']);
    }

    private static function steps(Schema $schema): void
    {
        $table = $schema->createTable('fw_steps');
        $table->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('title', Types::STRING, [
            'length' => 255,
        ]);
        $table->addColumn('position', Types::INTEGER);
        $table->addColumn('step_instruction', Types::TEXT);
        $table->addColumn('form_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->setPrimaryKey(['uuid']);
        $table->addIndex(['form_uuid'], 'IDX_55B1DFBD455E54B1');
        $table->addForeignKeyConstraint(self::FORM, ['form_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
        ], 'FK_55B1DFBD455E54B1');
    }

    private static function stepFields(Schema $schema): void
    {
        $table = $schema->createTable('fw_step_fields');
        $table->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('position', Types::INTEGER);
        $table->addColumn('required', Types::BOOLEAN);
        $table->addColumn('overrides', Types::JSON, [
            'notnull' => false,
        ]);
        $table->addColumn('include_in_admin_mail', Types::BOOLEAN);
        $table->addColumn('include_in_customer_mail', Types::BOOLEAN);
        $table->addColumn('width', Types::INTEGER);
        $table->addColumn('base_price', Types::DECIMAL, [
            'notnull' => false,
            'precision' => 10,
            'scale' => 2,
        ]);
        $table->addColumn('step_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('field_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->setPrimaryKey(['uuid']);
        $table->addUniqueIndex(['field_uuid'], 'UNIQ_14B09DE7C2B3391C');
        $table->addIndex(['step_uuid'], 'IDX_14B09DE79FE9CDF7');
        $table->addForeignKeyConstraint('fw_steps', ['step_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
        ], 'FK_14B09DE79FE9CDF7');
        $table->addForeignKeyConstraint('fw_fields', ['field_uuid'], ['uuid'], [
            'onDelete' => 'RESTRICT',
        ], 'FK_14B09DE7C2B3391C');
    }

    private static function submissions(Schema $schema): void
    {
        $table = $schema->createTable('fw_submission');
        $table->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->addColumn('data', Types::JSON);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $table->addColumn('status', Types::STRING, [
            'length' => 20,
        ]);
        $table->addColumn('total_amount_cents', Types::INTEGER, [
            'notnull' => false,
        ]);
        $table->addColumn('currency', Types::STRING, [
            'length' => 3,
            'default' => 'EUR',
        ]);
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
        $table->addColumn('form_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $table->setPrimaryKey(['uuid']);
        $table->addIndex(['form_uuid'], 'IDX_2279301D455E54B1');
        $table->addForeignKeyConstraint(self::FORM, ['form_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
        ], 'FK_2279301D455E54B1');
    }
}
