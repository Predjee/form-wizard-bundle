<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-800a: baseline, the v0.4.2 schema. Creates the bundle tables on a fresh database, so the later bundle
 * migrations always find a known starting point. Hosts that already have `fw_forms` (installed with 0.4.x via
 * `migrations:diff`) skip it; Doctrine still records it as executed.
 *
 * Generated from the v0.4.2 entity mappings with the underscore naming strategy, index and foreign key names
 * included, so the result is identical to what a v0.4.2 host got from `migrations:diff`.
 *
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20260401000000 extends AbstractMigration
{
    private const string FORM = 'fw_forms';

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array TABLES = [
        'fw_forms' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'title' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'enabled' => [Types::BOOLEAN, []],
                'show_summary' => [Types::BOOLEAN, []],
                'show_receipt' => [Types::BOOLEAN, []],
                'submit_label' => [
                    Types::STRING, [
                        'length' => 150,
                        'notnull' => false,
                    ]],
                'success_title' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'success_text' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'success_link' => [
                    Types::JSON, [
                        'notnull' => false,
                    ]],
                'subject' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'from_email' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'from_name' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'mail_text_admin' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'mail_text_customer' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'disable_admin_mails' => [Types::BOOLEAN, []],
                'disable_customer_mails' => [Types::BOOLEAN, []],
                'include_form_copy_in_customer_mail' => [Types::BOOLEAN, []],
                'receivers' => [
                    Types::JSON, [
                        'notnull' => false,
                    ]],
                'customer_email_to_field' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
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
                'fixed_amount' => [
                    Types::DECIMAL, [
                        'precision' => 10,
                        'scale' => 2,
                        'notnull' => false,
                    ]],
                'revision' => [Types::INTEGER, []],
                'render_variant' => [
                    Types::STRING, [
                        'length' => 50,
                    ]],
            ],
            'primary' => ['uuid'],
        ],
        'fw_fields' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'name' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'label' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'type' => [
                    Types::STRING, [
                        'length' => 64,
                    ]],
                'config' => [Types::JSON, []],
            ],
            'primary' => ['uuid'],
        ],
        'fw_steps' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'title' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'position' => [Types::INTEGER, []],
                'step_instruction' => [Types::TEXT, []],
                'form_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['uuid'],
            'indexes' => [
                'IDX_55B1DFBD455E54B1' => ['form_uuid'],
            ],
            'foreignKeys' => [
                'FK_55B1DFBD455E54B1' => ['form_uuid', 'fw_forms', 'uuid', 'CASCADE'],
            ],
        ],
        'fw_step_fields' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'position' => [Types::INTEGER, []],
                'required' => [Types::BOOLEAN, []],
                'overrides' => [
                    Types::JSON, [
                        'notnull' => false,
                    ]],
                'include_in_admin_mail' => [Types::BOOLEAN, []],
                'include_in_customer_mail' => [Types::BOOLEAN, []],
                'width' => [Types::INTEGER, []],
                'base_price' => [
                    Types::DECIMAL, [
                        'precision' => 10,
                        'scale' => 2,
                        'notnull' => false,
                    ]],
                'step_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'field_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['uuid'],
            'unique' => [
                'UNIQ_14B09DE7C2B3391C' => ['field_uuid'],
            ],
            'indexes' => [
                'IDX_14B09DE79FE9CDF7' => ['step_uuid'],
            ],
            'foreignKeys' => [
                'FK_14B09DE79FE9CDF7' => ['step_uuid', 'fw_steps', 'uuid', 'CASCADE'],
                'FK_14B09DE7C2B3391C' => ['field_uuid', 'fw_fields', 'uuid', 'RESTRICT'],
            ],
        ],
        'fw_submission' => [
            'columns' => [
                'uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'data' => [Types::JSON, []],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
                'status' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'total_amount_cents' => [
                    Types::INTEGER, [
                        'notnull' => false,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                        'default' => 'EUR',
                    ]],
                'payment_reference' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'provider' => [
                    Types::STRING, [
                        'length' => 50,
                        'notnull' => false,
                    ]],
                'return_url_signed' => [
                    Types::STRING, [
                        'length' => 2048,
                        'notnull' => false,
                    ]],
                'form_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['uuid'],
            'indexes' => [
                'IDX_2279301D455E54B1' => ['form_uuid'],
            ],
            'foreignKeys' => [
                'FK_2279301D455E54B1' => ['form_uuid', 'fw_forms', 'uuid', 'CASCADE'],
            ],
        ],
    ];

    public function getDescription(): string
    {
        return 'Form wizard: baseline schema of v0.4.2 (fresh installs only)';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf($schema->hasTable(self::FORM), 'fw_forms already exists: database predates the bundle migrations.');

        $target = MigrationSchema::withTables($schema, self::TABLES, $this->sm->createSchemaConfig()->getDefaultTableOptions());
        foreach (MigrationSchema::diffSql($this->sm, $this->platform, $schema, $target) as $sql) {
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
}
