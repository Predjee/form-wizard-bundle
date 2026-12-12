<?php

declare(strict_types=1);

namespace Yiggle\Hive\Migrations;

use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Intl\Countries;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\SubmissionReference;

/**
 * 0.5 to 0.6 in one migration, as every release ships at most one. In order:
 *
 * - The new tables and columns: discount code series, orders with stored lines and a tax decision per line, tax
 *   rates, shop settings, invoices, refunds, reservations, form kinds, the sent-mail log's claim and the definition
 *   every submission was answered against; the form's unused enabled flag goes.
 * - Data: the sent-mail log gets the admin mail of every confirmed submission, price fields get tax categories
 *   instead of Dutch rates, the repeatable group gets its new field type key, mail texts keep their variable chips, existing submissions get a reconstructed form definition, payment modes become how
 *   visitors pay.
 * - Every `fw_*` table becomes `hive_*` with its keys, the Sulu rows that name the bundle follow, and roles get
 *   the permissions per task they had through the forms and submissions permissions.
 *
 * Index and key names are the ones the ORM mapping generates, so a fresh install and an upgrade end on the same
 * schema.
 *
 * @phpstan-import-type ColumnSpec from MigrationSchema
 * @phpstan-import-type TableSpec from MigrationSchema
 */
final class Version20261215120000 extends AbstractMigration
{
    /**
     * PHP turns the numeric keys into integers; taxSettings() compares them as strings.
     *
     * @var array<array-key, string>
     */
    public const array VAT_CATEGORIES = [
        '21' => 'standard',
        '9' => 'reduced',
        '0' => 'zero',
    ];

    private const int VIEW = 64;

    private const int EDIT = 16;

    /**
     * New context => [0.5 context under its new name, permission bits taken over from it].
     */
    private const array TASK_GRANTS = [
        'yiggle.hive.integrations' => ['yiggle.hive.forms', self::VIEW | self::EDIT],
        'yiggle.hive.payment' => ['yiggle.hive.forms', self::VIEW | self::EDIT],
        'yiggle.hive.shop_settings' => ['yiggle.hive.forms', self::VIEW | self::EDIT],
        'yiggle.hive.submissions_export' => ['yiggle.hive.submissions', self::VIEW],
    ];

    /**
     * @var TableSpec
     */
    private const array SERIES_TABLE = [
        'columns' => [
            'uuid' => [
                Types::STRING, [
                    'length' => 36,
                ]],
            'name' => [
                Types::STRING, [
                    'length' => 120,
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
            'forms' => [Types::JSON, []],
            'active' => [
                Types::BOOLEAN, [
                    'default' => true,
                ]],
            'created_at' => [Types::DATETIME_IMMUTABLE, []],
            'prefix' => [
                Types::STRING, [
                    'length' => 20,
                    'default' => '',
                ]],
            'code_length' => [
                Types::INTEGER, [
                    'default' => 10,
                ]],
        ],
        'primary' => ['uuid'],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array CODE_COLUMNS = [
        'series_uuid' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
        'held_by' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
        'held_until' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
        'used_by' => [
            Types::STRING, [
                'length' => 36,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array ORDER_TABLES = [
        'fw_orders' => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'total_cents' => [Types::INTEGER, []],
                'state' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'placed_at' => [Types::DATETIME_IMMUTABLE, []],
                'paid_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'cancelled_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'UNIQ_EE95B11A43793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_EE95B11A43793BC9' => ['submission_uuid', 'fw_submission', 'uuid', 'CASCADE'],
            ],
        ],
        'fw_order_lines' => [
            'columns' => [
                'id' => [
                    Types::INTEGER, [
                        'autoincrement' => true,
                    ]],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'position' => [Types::INTEGER, []],
                'kind' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'label' => [Types::TEXT, []],
                'description' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'group_key' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'group_title' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'item_title' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'quantity' => [Types::INTEGER, []],
                'unit_price_cents' => [Types::INTEGER, []],
                'unit_price_includes_tax' => [Types::BOOLEAN, []],
                'discount_share_cents' => [Types::INTEGER, []],
                'net_cents' => [Types::INTEGER, []],
                'tax_cents' => [Types::INTEGER, []],
                'gross_cents' => [Types::INTEGER, []],
                'source_field' => [
                    Types::STRING, [
                        'length' => 36,
                        'notnull' => false,
                    ]],
                'source_key' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'source_option' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'indexes' => [
                'IDX_8BD44B7E8D9F6D38' => ['order_id'],
            ],
            'foreignKeys' => [
                'FK_8BD44B7E8D9F6D38' => ['order_id', 'fw_orders', 'id', 'CASCADE'],
            ],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array TAX_DECISION_COLUMNS = [
        'tax_category' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
        'tax_rate_ppm' => [
            Types::INTEGER, [
                'notnull' => false,
            ]],
        'tax_jurisdiction' => [
            Types::STRING, [
                'length' => 32,
                'notnull' => false,
            ]],
        'tax_scheme' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
        'tax_name' => [
            Types::STRING, [
                'length' => 30,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array TAX_RATE_TABLES = [
        'fw_tax_rates' => [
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
                'rate_ppm' => [Types::INTEGER, []],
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

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array SHOP_SETTINGS_TABLES = [
        'fw_shop_settings' => [
            'columns' => [
                'id' => [Types::INTEGER, []],
                'company_name' => [
                    Types::STRING, [
                        'length' => 120,
                        'notnull' => false,
                    ]],
                'address' => [
                    Types::STRING, [
                        'length' => 160,
                        'notnull' => false,
                    ]],
                'postal_code' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'city' => [
                    Types::STRING, [
                        'length' => 80,
                        'notnull' => false,
                    ]],
                'country' => [
                    Types::STRING, [
                        'length' => 2,
                    ]],
                'subdivision' => [
                    Types::STRING, [
                        'length' => 3,
                        'notnull' => false,
                    ]],
                'tax_number' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'chamber_of_commerce_number' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'iban' => [
                    Types::STRING, [
                        'length' => 34,
                        'notnull' => false,
                    ]],
                'invoice_email' => [
                    Types::STRING, [
                        'length' => 180,
                        'notnull' => false,
                    ]],
                'payment_term_days' => [Types::INTEGER, []],
                'charges_tax' => [Types::BOOLEAN, []],
                'invoice_prefix' => [
                    Types::STRING, [
                        'length' => 12,
                    ]],
                'invoice_number_with_year' => [Types::BOOLEAN, []],
                'invoice_number_digits' => [Types::INTEGER, []],
                'updated_at' => [Types::DATETIME_IMMUTABLE, []],
            ],
            'primary' => ['id'],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array BUYER_SETTINGS_COLUMNS = [
        'buyers' => [
            Types::STRING, [
                'length' => 30,
                'default' => 'consumers',
            ]],
        'sales_region' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'home_country',
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array BUYER_ORDER_COLUMNS = [
        'customer_country' => [
            Types::STRING, [
                'length' => 2,
                'notnull' => false,
            ]],
        'customer_business' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
        'customer_company_name' => [
            Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]],
        'customer_tax_id' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
        'customer_subdivision' => [
            Types::STRING, [
                'length' => 3,
                'notnull' => false,
            ]],
        'customer_postal_code' => [
            Types::STRING, [
                'length' => 20,
                'notnull' => false,
            ]],
    ];

    /**
     * What the weekly check of the official rates found, without the table prefix.
     *
     * @var TableSpec
     */
    private const array TAX_RATE_FINDINGS_TABLE = [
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
            'kind' => [
                Types::STRING, [
                    'length' => 30,
                ]],
            'applies_on' => [Types::DATE_IMMUTABLE, []],
            'official_rates' => [Types::JSON, []],
            'shop_rate_basis_points' => [
                Types::INTEGER, [
                    'notnull' => false,
                ]],
            'found_at' => [Types::DATETIME_IMMUTABLE, []],
        ],
        'primary' => ['id'],
    ];

    private const array FORM_DEFINITIONS_TABLE = [
        'columns' => [
            'hash' => [
                Types::STRING, [
                    'length' => 64,
                ]],
            'form_uuid' => [
                Types::STRING, [
                    'length' => 36,
                ]],
            'definition' => [Types::JSON, []],
            'reconstructed' => [Types::BOOLEAN, []],
            'created_at' => [Types::DATETIME_IMMUTABLE, []],
        ],
        'primary' => ['hash'],
        'indexes' => [
            'idx_hive_form_definitions_form' => ['form_uuid'],
        ],
    ];

    /**
     * @var array<string, array<non-empty-string, ColumnSpec>>
     */
    private const array SUPPLY_KIND_COLUMNS = [
        'form_payment_settings' => [
            'supply_kind' => [
                Types::STRING, [
                    'length' => 20,
                    'default' => 'admission',
                ]],
        ],
        'shop_settings' => [
            'above_eu_threshold' => [
                Types::BOOLEAN, [
                    'notnull' => false,
                ]],
        ],
        'order_lines' => [
            'supply_kind' => [
                Types::STRING, [
                    'length' => 20,
                    'notnull' => false,
                ]],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array VAT_CHECK_SHOP_COLUMNS = [
        'check_vat_numbers' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array VAT_REGISTRATION_SHOP_COLUMNS = [
        'vat_registrations_outside_eu' => [
            Types::JSON, [
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array VAT_CHECK_ORDER_COLUMNS = [
        'customer_tax_id_check' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'not_given',
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array INVOICE_SETTINGS_COLUMNS = [
        'invoice_mode' => [
            Types::STRING, [
                'length' => 20,
                'default' => 'off',
            ]],
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array INVOICE_TABLES = [
        'fw_invoices' => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'type' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'number' => [
                    Types::STRING, [
                        'length' => 32,
                    ]],
                'issue_key' => [
                    Types::STRING, [
                        'length' => 64,
                    ]],
                'issued_at' => [Types::DATETIME_IMMUTABLE, []],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'net_cents' => [Types::INTEGER, []],
                'tax_cents' => [Types::INTEGER, []],
                'total_cents' => [Types::INTEGER, []],
                'seller' => [Types::JSON, []],
                'customer' => [Types::JSON, []],
                'line_items' => [Types::JSON, []],
                'vat_breakdown' => [Types::JSON, []],
                'credited_invoice_number' => [
                    Types::STRING, [
                        'length' => 32,
                        'notnull' => false,
                    ]],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                        'notnull' => false,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_invoices_number' => ['number'],
                'fw_invoices_order_issue' => ['order_id', 'issue_key'],
            ],
            'indexes' => [
                'IDX_65950D2D8D9F6D38' => ['order_id'],
            ],
            'foreignKeys' => [
                'FK_65950D2D8D9F6D38' => ['order_id', 'fw_orders', 'id', 'SET NULL'],
            ],
        ],
        'fw_invoice_sequences' => [
            'columns' => [
                'series' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'number_year' => [Types::INTEGER, []],
                'last_number' => [Types::INTEGER, []],
            ],
            'primary' => ['series', 'number_year'],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array REFUND_ORDER_COLUMNS = [
        'refunded_at' => [
            Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array REFUND_TABLES = [
        'fw_refunds' => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'currency' => [
                    Types::STRING, [
                        'length' => 3,
                    ]],
                'status' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'provider_reference' => [
                    Types::STRING, [
                        'length' => 255,
                        'notnull' => false,
                    ]],
                'settled_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'sequence' => [Types::INTEGER, []],
                'idempotency_key' => [
                    Types::STRING, [
                        'length' => 64,
                    ]],
                'amount_cents' => [Types::INTEGER, []],
                'line_items' => [Types::JSON, []],
                'requested_at' => [Types::DATETIME_IMMUTABLE, []],
                'order_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'payment_id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_refunds_order_key' => ['order_id', 'idempotency_key'],
                'fw_refunds_order_sequence' => ['order_id', 'sequence'],
            ],
            'indexes' => [
                'IDX_C43EB6908D9F6D38' => ['order_id'],
                'IDX_C43EB6904C3A3BB' => ['payment_id'],
            ],
            'foreignKeys' => [
                'FK_C43EB6908D9F6D38' => ['order_id', 'fw_orders', 'id', 'CASCADE'],
                'FK_C43EB6904C3A3BB' => ['payment_id', 'fw_submission_payment', 'id', 'CASCADE'],
            ],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array RESERVATION_REFUND_COLUMNS = [
        'releases_places' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, TableSpec>
     */
    private const array RESERVATION_TABLES = [
        'fw_reservations' => [
            'columns' => [
                'id' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
                'item_reference' => [
                    Types::STRING, [
                        'length' => 255,
                    ]],
                'quantity' => [Types::INTEGER, []],
                'state' => [
                    Types::STRING, [
                        'length' => 20,
                    ]],
                'expires_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'created_at' => [Types::DATETIME_IMMUTABLE, []],
                'released_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
                'over_limit' => [
                    Types::INTEGER, [
                        'default' => 0,
                    ]],
                'submission_uuid' => [
                    Types::STRING, [
                        'length' => 36,
                    ]],
            ],
            'primary' => ['id'],
            'unique' => [
                'fw_reservations_submission_item' => ['submission_uuid', 'item_reference'],
            ],
            'indexes' => [
                'fw_reservations_item_state' => ['item_reference', 'state'],
                'IDX_6DD70D6143793BC9' => ['submission_uuid'],
            ],
            'foreignKeys' => [
                'FK_6DD70D6143793BC9' => ['submission_uuid', 'fw_submission', 'uuid', 'CASCADE'],
            ],
        ],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array FORM_COLUMNS = [
        'kind' => [
            Types::STRING, [
                'length' => 64,
                'default' => 'form',
            ]],
        'place_per_row_of' => [
            Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]],
        'follow_up' => [
            Types::BOOLEAN, [
                'default' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array KIND_STEP_COLUMNS = [
        'kind_step' => [
            Types::STRING, [
                'length' => 64,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, ColumnSpec>
     */
    private const array LINE_ITEM_COLUMNS = [
        'item_reference' => [
            Types::STRING, [
                'length' => 255,
                'notnull' => false,
            ]],
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array TABLES = [
        'fw_forms' => 'hive_forms',
        'fw_steps' => 'hive_steps',
        'fw_fields' => 'hive_fields',
        'fw_step_fields' => 'hive_step_fields',
        'fw_submission' => 'hive_submission',
        'fw_submission_payment' => 'hive_submission_payment',
        'fw_sent_notifications' => 'hive_sent_notifications',
        'fw_webhook_attempts' => 'hive_webhook_attempts',
        'fw_reservations' => 'hive_reservations',
        'fw_form_payment_settings' => 'hive_form_payment_settings',
        'fw_discount_code_series' => 'hive_discount_code_series',
        'fw_discount_codes' => 'hive_discount_codes',
        'fw_shop_settings' => 'hive_shop_settings',
        'fw_tax_rates' => 'hive_tax_rates',
        'fw_tax_rate_findings' => 'hive_tax_rate_findings',
        'fw_orders' => 'hive_orders',
        'fw_order_lines' => 'hive_order_lines',
        'fw_refunds' => 'hive_refunds',
        'fw_invoice_sequences' => 'hive_invoice_sequences',
        'fw_invoices' => 'hive_invoices',
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array SECURITY_CONTEXTS = [
        'yiggle.dynamic_form_wizard' => 'yiggle.hive.forms',
        'yiggle.dynamic_form_wizard_submissions' => 'yiggle.hive.submissions',
        'yiggle.dynamic_form_wizard_processing' => 'yiggle.hive.processing',
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array RESOURCE_KEYS = [
        'fw_forms' => 'hive_forms',
        'fw_submissions' => 'hive_submissions',
        'fw_discount_codes' => 'hive_discount_codes',
        'fw_failed_messages' => 'hive_failed_messages',
        'fw_unconfirmed_submissions' => 'hive_unconfirmed_submissions',
    ];

    /**
     * Per-form permissions name the form class, whose name changed. A host's own form class keeps its name, so
     * only the bundle's default class moves.
     */
    /**
     * The tables of 0.5 with a query that finds a row, in an order that drops every table before the tables it refers to.
     */
    private const array BASELINE_TABLES_CHILDREN_FIRST = [
        'fw_webhook_attempts' => 'SELECT 1 FROM fw_webhook_attempts',
        'fw_sent_notifications' => 'SELECT 1 FROM fw_sent_notifications',
        'fw_submission_payment' => 'SELECT 1 FROM fw_submission_payment',
        'fw_submission' => 'SELECT 1 FROM fw_submission',
        'fw_step_fields' => 'SELECT 1 FROM fw_step_fields',
        'fw_fields' => 'SELECT 1 FROM fw_fields',
        'fw_steps' => 'SELECT 1 FROM fw_steps',
        'fw_form_payment_settings' => 'SELECT 1 FROM fw_form_payment_settings',
        'fw_discount_codes' => 'SELECT 1 FROM fw_discount_codes',
        'fw_forms' => 'SELECT 1 FROM fw_forms',
    ];

    private const string OLD_FORM_CLASS = 'Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm';

    private const string OLD_CHIP_ATTRIBUTE = 'data-fw-variable';

    private const string CHIP_ATTRIBUTE = 'data-hive-variable';

    private const int SEARCH_TEXT_BATCH = 500;

    /**
     * Field types whose answer the inbox search leaves out: text shown to the visitor and uploaded files.
     */
    private const array UNSEARCHED_FIELD_TYPES = ['content_block', 'file_upload'];

    private const array YES_NO_FIELD_TYPES = ['checkbox', 'checkbox_with_price', 'consent'];

    /**
     * Field types whose answers the inbox filters on, as ChoiceAnswers finds them among the 0.5 types.
     */
    private const array CHOICE_FIELD_TYPES = ['choice_with_price', 'radio_with_price'];

    /**
     * Field type keys that changed name.
     *
     * @var array<non-empty-string, non-empty-string>
     */
    private const array FIELD_TYPES = [
        'wizard_repeatable_group' => 'repeatable_group',
    ];

    /**
     * Doctrine names generated keys after the table, so `IDX_`, `UNIQ_` and `FK_` names carry its hash.
     */
    private const array GENERATED_KEY_PREFIXES = ['IDX_', 'UNIQ_', 'FK_'];

    #[\Override]
    public function getDescription(): string
    {
        return 'Yiggle Hive 0.6: permissions per task, mail log, commerce, form kinds, payment modes and the rename to hive_* tables';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        if ($schema->hasTable('hive_forms')) {
            $this->skipIf(! $this->dropTablesOfAnEarlierBaseline($schema), 'The database is already on 0.6.');

            return;
        }
        $this->abortIf(! $schema->hasTable('fw_forms'), 'fw_forms does not exist: earlier migrations have not run.');

        $to = $this->migrateTo($schema, $this->withNewTablesAndColumns($schema));
        $this->logAdminMails();
        $this->priceFieldsWithTaxCategories();
        $this->fieldTypes();
        $this->mailVariableChips($schema);
        $this->reconstructFormDefinitions();
        $this->submissionReferences();
        $this->paymentModes();
        $this->followUpWhereHandled();
        $to = $this->migrateTo($to, self::withRequiredReferences(self::withClaimedMails($to)));
        $this->renameTables($to);
        $this->moveSuluRows();
        $this->grantPermissionsPerTask();
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('0.6 cannot be folded back into 0.5; restore a database backup instead.');
    }

    /**
     * Writes the tax settings of a price field, also inside a repeatable group, with the keys `taxCategory` and
     * `pricesExcludeTax`; a 0.5 Dutch rate becomes its category.
     *
     * @param array<mixed> $config
     * @return array<mixed>
     */
    public static function taxSettings(array $config): array
    {
        $rewritten = [];
        foreach ($config as $key => $value) {
            if ($key === 'vatRate') {
                $rewritten['taxCategory'] = (\is_string($value) || \is_int($value)) ? (self::VAT_CATEGORIES[(string) $value] ?? $value) : $value;
            } elseif ($key === 'pricesExcludeVat') {
                $rewritten['pricesExcludeTax'] = $value;
            } else {
                $rewritten[$key] = \is_array($value) ? self::taxSettings($value) : $value;
            }
        }

        return $rewritten;
    }

    /**
     * Only adds the permissions a role had access for: a 0.5 database knows none of these contexts.
     */
    private function grantPermissionsPerTask(): void
    {
        if (! $this->hasTable('se_permissions')) {
            return;
        }

        foreach (self::TASK_GRANTS as $context => [$source, $bits]) {
            $this->addSql(
                \sprintf(
                    'INSERT INTO se_permissions (context, permissions, idRoles)'
                    . ' SELECT :context, source.permissions & %1$d, source.idRoles FROM se_permissions source'
                    . ' WHERE source.context = :source AND (source.permissions & %2$d) <> 0',
                    $bits,
                    self::VIEW,
                ),
                [
                    'context' => $context,
                    'source' => $source,
                ],
            );
        }
    }

    /**
     * New tables are empty on 0.5, so they start in their final shape. New columns default to what 0.5 did:
     * consumers in the seller's own country, admission, no invoices, no VAT number check.
     */
    private function withNewTablesAndColumns(Schema $schema): Schema
    {
        // Taken from fw_discount_codes, not fw_forms: hosts installed before v0.5.0-rc.3 have that one in the
        // server's default collation.
        $to = MigrationSchema::withTables($schema, [
            'fw_discount_code_series' => self::SERIES_TABLE,
        ], $this->tableOptions($schema->getTable('fw_discount_codes')));
        $to = MigrationSchema::withTables($to, [
            ...self::ORDER_TABLES,
            ...self::TAX_RATE_TABLES,
            ...self::SHOP_SETTINGS_TABLES,
            'fw_tax_rate_findings' => self::TAX_RATE_FINDINGS_TABLE,
            ...self::INVOICE_TABLES,
            ...self::REFUND_TABLES,
            ...self::RESERVATION_TABLES,
            'hive_form_definitions' => self::FORM_DEFINITIONS_TABLE,
        ], $this->tableOptions($schema->getTable('fw_submission')));

        foreach ([
            'fw_discount_codes' => self::CODE_COLUMNS,
            'fw_sent_notifications' => [
                'claimed_at' => [
                    Types::DATETIME_IMMUTABLE, [
                        'notnull' => false,
                    ]],
            ],
            'fw_forms' => self::FORM_COLUMNS,
            'fw_steps' => self::KIND_STEP_COLUMNS,
            'fw_submission' => [
                'definition_hash' => [
                    Types::STRING, [
                        'length' => 64,
                        'notnull' => false,
                    ]],
                'reference' => [
                    Types::STRING, [
                        'length' => SubmissionReference::LENGTH,
                        'notnull' => false,
                    ]],
                'search_text' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
                'answer_keys' => [
                    Types::TEXT, [
                        'notnull' => false,
                    ]],
            ],
            'fw_form_payment_settings' => [
                ...self::BUYER_SETTINGS_COLUMNS,
                ...self::SUPPLY_KIND_COLUMNS['form_payment_settings'],
                ...self::INVOICE_SETTINGS_COLUMNS,
            ],
            'fw_orders' => [...self::BUYER_ORDER_COLUMNS, ...self::VAT_CHECK_ORDER_COLUMNS, ...self::REFUND_ORDER_COLUMNS],
            'fw_order_lines' => [...self::TAX_DECISION_COLUMNS, ...self::SUPPLY_KIND_COLUMNS['order_lines'], ...self::LINE_ITEM_COLUMNS],
            'fw_shop_settings' => [
                ...self::SUPPLY_KIND_COLUMNS['shop_settings'],
                ...self::VAT_CHECK_SHOP_COLUMNS,
                ...self::VAT_REGISTRATION_SHOP_COLUMNS,
            ],
            'fw_refunds' => self::RESERVATION_REFUND_COLUMNS,
        ] as $table => $columns) {
            $to = MigrationSchema::withColumns($to, $table, $columns);
        }

        $to = MigrationSchema::withKeys($to, 'fw_discount_codes', [
            'IDX_FA8C1D653438D164' => ['series_uuid'],
        ], [
            'FK_FA8C1D653438D164' => ['series_uuid', 'fw_discount_code_series', 'uuid', 'CASCADE'],
        ]);
        $to = MigrationSchema::withKeys($to, 'fw_submission', [
            'IDX_1C659CC44069D6C' => ['definition_hash'],
        ], [
            'FK_1C659CC44069D6C' => ['definition_hash', 'hive_form_definitions', 'hash', 'RESTRICT'],
        ]);

        // The form's enabled flag had no effect since the published status replaced it.
        return MigrationSchema::withoutColumns($to, 'fw_forms', ['enabled']);
    }

    /**
     * A confirmation covered both mails, so each gets an admin mail entry sent at the same time.
     */
    private function logAdminMails(): void
    {
        $this->addSql('UPDATE fw_sent_notifications SET claimed_at = sent_at');
        $this->addSql("INSERT INTO fw_sent_notifications (submission_uuid, type, claimed_at, sent_at) SELECT submission_uuid, 'admin_notification', claimed_at, sent_at FROM fw_sent_notifications WHERE type = 'confirmation'");
    }

    /**
     * A notification is claimed before it is sent.
     */
    private static function withClaimedMails(Schema $schema): Schema
    {
        return $schema->edit()->modifyTableByUnquotedName('fw_sent_notifications', static function (TableEditor $editor): void {
            foreach ([
                'claimed_at' => true,
                'sent_at' => false,
            ] as $column => $notNull) {
                $editor->modifyColumnByUnquotedName($column, static function (ColumnEditor $columnEditor) use ($notNull): void {
                    $columnEditor->setNotNull($notNull);
                });
            }
        })->create();
    }

    /**
     * Every submission gets the short reference people read out, unique like that of a new one, the text the inbox
     * search finds it by (the reference and its answers as the editor reads them) and the choices the inbox filters on.
     */
    private function submissionReferences(): void
    {
        $taken = [];
        $steps = [];
        $definitions = [];
        $after = null;
        do {
            $batch = $after === null
                ? $this->connection->fetchAllAssociative('SELECT uuid, form_uuid, created_at, data FROM fw_submission ORDER BY created_at, uuid LIMIT ' . self::SEARCH_TEXT_BATCH)
                : $this->connection->fetchAllAssociative(
                    'SELECT uuid, form_uuid, created_at, data FROM fw_submission WHERE created_at > ? OR (created_at = ? AND uuid > ?) ORDER BY created_at, uuid LIMIT ' . self::SEARCH_TEXT_BATCH,
                    [$after[0], $after[0], $after[1]],
                );
            foreach ($batch as $row) {
                do {
                    $reference = SubmissionReference::generate()->value;
                } while (isset($taken[$reference]));
                $taken[$reference] = true;
                $formUuid = (string) $row['form_uuid'];
                $steps[$formUuid] ??= $this->stepDefinitions($formUuid);
                $data = json_decode((string) $row['data'], true, flags: \JSON_THROW_ON_ERROR);
                $answers = \is_array($data) ? $data : [];
                $this->addSql('UPDATE fw_submission SET reference = ?, search_text = ?, answer_keys = ? WHERE uuid = ?', [
                    $reference,
                    SearchText::of($reference, ...self::answerTexts($steps[$formUuid], $answers))->value,
                    AnswerKeys::of(
                        $definitions[$formUuid] ??= FormDefinition::fromArray([
                            'formUuid' => $formUuid,
                            'steps' => $steps[$formUuid],
                        ]),
                        $answers,
                        static fn (string $type): bool => \in_array($type, self::CHOICE_FIELD_TYPES, true),
                    )->value,
                    $row['uuid'],
                ]);
                $after = [(string) $row['created_at'], (string) $row['uuid']];
            }
        } while (\count($batch) === self::SEARCH_TEXT_BATCH);
    }

    /**
     * The answers to the questions of the form as the inbox shows them: option labels, the yes or no label of a
     * field that has one, countries by name, dates as day-month-year and the answers in every row of a group.
     *
     * @param list<array<string, mixed>> $steps in the format of stepDefinitions()
     * @param array<mixed>               $data
     *
     * @return list<string>
     */
    private static function answerTexts(array $steps, array $data): array
    {
        $texts = [];
        foreach ($steps as $step) {
            $answers = $data[$step['uuid']] ?? null;
            foreach (\is_array($answers) && \is_array($step['fields']) ? $step['fields'] : [] as $field) {
                if (\is_array($field) && ! \in_array($field['type'], self::UNSEARCHED_FIELD_TYPES, true)) {
                    array_push($texts, ...self::answerText($answers[$field['name']] ?? null, (string) $field['type'], \is_array($field['config']) ? $field['config'] : []));
                }
            }
        }

        return $texts;
    }

    /**
     * @param array<mixed> $config
     *
     * @return list<string>
     */
    private static function answerText(mixed $value, string $type, array $config): array
    {
        if (\is_array($value) && \is_string($value['date'] ?? null) && \array_key_exists('timezone_type', $value)) {
            $value = substr($value['date'], 0, 10);
        }
        if (\is_array($value)) {
            $rowFields = \is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [];
            if ($rowFields === []) {
                return array_merge(...array_map(static fn (mixed $item): array => self::answerText($item, $type, $config), array_values($value)));
            }
            $texts = [];
            foreach (array_is_list($value) ? $value : [$value] as $row) {
                foreach ($rowFields as $rowField) {
                    if (\is_array($row) && \is_array($rowField) && \is_string($rowField['name'] ?? null)) {
                        array_push($texts, ...self::answerText($row[$rowField['name']] ?? null, (string) ($rowField['type'] ?? ''), $rowField));
                    }
                }
            }

            return $texts;
        }
        if ($value === null || $value === '' || ! \is_scalar($value)) {
            return [];
        }
        foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
            if (\is_array($option) && (string) ($option['value'] ?? '') === (string) $value) {
                return [(string) ($option['label'] ?? $value)];
            }
        }
        if (\is_bool($value) || \in_array($type, self::YES_NO_FIELD_TYPES, true)) {
            $label = \in_array($value, [true, 1, '1'], true)
                ? $config['receiptLabelYes'] ?? $config['yesLabel'] ?? null
                : $config['receiptLabelNo'] ?? $config['noLabel'] ?? null;

            return \is_string($label) && $label !== '' ? [$label] : [];
        }
        if ($type === 'country' && \is_string($value) && Countries::exists($value)) {
            return [Countries::getName($value)];
        }
        $date = $type === 'date' && \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return [$date !== false ? $date->format('d-m-Y') : (string) $value];
    }

    private static function withRequiredReferences(Schema $schema): Schema
    {
        $required = $schema->edit()->modifyTableByUnquotedName('fw_submission', static function (TableEditor $editor): void {
            $editor->modifyColumnByUnquotedName('reference', static function (ColumnEditor $columnEditor): void {
                $columnEditor->setNotNull(true);
            });
            $editor->modifyColumnByUnquotedName('search_text', static function (ColumnEditor $columnEditor): void {
                $columnEditor->setNotNull(true);
            });
            $editor->modifyColumnByUnquotedName('answer_keys', static function (ColumnEditor $columnEditor): void {
                $columnEditor->setNotNull(true);
            });
        })->create();

        return MigrationSchema::withUniqueKeys($required, 'fw_submission', [
            'hive_submission_reference' => ['reference'],
        ]);
    }

    private function priceFieldsWithTaxCategories(): void
    {
        foreach ($this->connection->fetchAllAssociative("SELECT uuid, config FROM fw_fields WHERE config LIKE '%vatRate%' OR config LIKE '%pricesExcludeVat%'") as $row) {
            $config = json_decode((string) $row['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config)) {
                continue;
            }
            $rewritten = self::taxSettings($config);
            if ($rewritten !== $config) {
                $this->addSql('UPDATE fw_fields SET config = ? WHERE uuid = ?', [
                    json_encode($rewritten, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR),
                    $row['uuid'],
                ]);
            }
        }
    }

    /**
     * Every submission refers to the steps and questions it was answered against. Those of submissions placed before
     * are rebuilt from the form as it is now and marked as reconstructed.
     */
    private function reconstructFormDefinitions(): void
    {
        $now = new \DateTimeImmutable()->format('Y-m-d H:i:s');
        foreach ($this->connection->fetchFirstColumn('SELECT DISTINCT form_uuid FROM fw_submission') as $formUuid) {
            $definition = FormDefinition::fromArray([
                'formUuid' => (string) $formUuid,
                'steps' => $this->stepDefinitions((string) $formUuid),
            ]);
            $this->addSql('INSERT INTO hive_form_definitions (hash, form_uuid, definition, reconstructed, created_at) VALUES (?, ?, ?, 1, ?)', [
                $definition->hash(),
                $definition->formUuid,
                json_encode($definition->toArray(), \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR),
                $now,
            ]);
            $this->addSql('UPDATE fw_submission SET definition_hash = ? WHERE form_uuid = ?', [$definition->hash(), $definition->formUuid]);
        }
    }

    /**
     * The steps of a form with their questions, in the format of FormDefinition::toArray(), read from the 0.5 tables.
     *
     * @return list<array<string, mixed>>
     */
    private function stepDefinitions(string $formUuid): array
    {
        $steps = $this->connection->fetchAllAssociative('SELECT uuid, title, position, step_instruction, conditions FROM fw_steps WHERE form_uuid = ? ORDER BY position, uuid', [$formUuid]);

        $definitions = [];
        foreach ($steps as $step) {
            $fields = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT sf.uuid, sf.required, sf.width, sf.include_in_admin_mail, sf.include_in_customer_mail, sf.base_price, sf.conditions, f.name, f.label, f.type, f.config FROM fw_step_fields sf JOIN fw_fields f ON f.uuid = sf.field_uuid WHERE sf.step_uuid = ? ORDER BY sf.position, sf.uuid',
                [$step['uuid']],
            ) as $field) {
                $config = json_decode((string) ($field['config'] ?? '[]'), true, flags: \JSON_THROW_ON_ERROR);
                $fields[] = [
                    'uuid' => $field['uuid'],
                    'name' => $field['name'],
                    'label' => $field['label'],
                    'type' => self::FIELD_TYPES[$field['type']] ?? $field['type'],
                    'config' => \is_array($config) ? self::taxSettings($config) : [],
                    'required' => (bool) $field['required'],
                    'width' => (int) $field['width'],
                    'includeInAdminMail' => (bool) $field['include_in_admin_mail'],
                    'includeInCustomerMail' => (bool) $field['include_in_customer_mail'],
                    'basePrice' => $field['base_price'] === null ? null : (string) $field['base_price'],
                    'conditions' => self::conditions($field['conditions']),
                ];
            }
            $definitions[] = [
                'uuid' => $step['uuid'],
                'title' => $step['title'],
                'position' => (int) $step['position'],
                'instruction' => (string) ($step['step_instruction'] ?? ''),
                'kindStep' => null,
                'conditions' => self::conditions($step['conditions']),
                'fields' => $fields,
            ];
        }

        return $definitions;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function conditions(mixed $stored): ?array
    {
        $conditions = \is_string($stored) ? json_decode($stored, true, flags: \JSON_THROW_ON_ERROR) : null;
        if (! \is_array($conditions)) {
            return null;
        }

        /** @var array<string, mixed> $conditions */
        return ConditionSet::fromArray($conditions)->toArray();
    }

    /**
     * Renames the tables, then their keys in two steps: drop the foreign keys and rename the indexes, then add
     * the foreign keys under their new names. Doctrine matches foreign keys by definition, not name, so one diff would
     * not rename them.
     */
    private function renameTables(Schema $schema): void
    {
        $tables = array_filter(self::TABLES, $schema->hasTable(...), \ARRAY_FILTER_USE_KEY);
        foreach ($tables as $old => $new) {
            $this->addSql($this->platform->getRenameTableSQL($old, $new));
        }

        $editor = $schema->edit();
        foreach ($tables as $old => $new) {
            $editor->renameTableByUnquotedName($old, $new);
        }
        $renamed = $editor->create();

        $withoutForeignKeys = $renamed->edit();
        $renamedKeys = $renamed->edit();
        foreach ($tables as $old => $new) {
            $table = $renamed->getTable($new);
            $indexes = [];
            foreach ($table->getIndexes() as $index) {
                $name = $index->getObjectName()->getIdentifier()->getValue();
                $newName = self::keyName($name, $old, $new);
                if ($newName !== $name) {
                    $indexes[$name] = $newName;
                }
            }
            $foreignKeys = [];
            foreach ($table->getForeignKeys() as $foreignKey) {
                $name = $foreignKey->getObjectName()?->getIdentifier()->getValue();
                $referenced = $foreignKey->getReferencedTableName()->getUnqualifiedName()->getValue();
                if ($name === null || (self::keyName($name, $old, $new) === $name && ! isset($tables[$referenced]))) {
                    continue;
                }
                $foreignKeys[$name] = self::renamedForeignKey($foreignKey, self::keyName($name, $old, $new), $tables[$referenced] ?? $referenced);
            }

            $renameIndexes = static function (TableEditor $editor) use ($indexes, $foreignKeys): void {
                foreach ($indexes as $name => $newName) {
                    $editor->renameIndexByUnquotedName($name, $newName);
                }
                foreach (array_keys($foreignKeys) as $name) {
                    $editor->dropForeignKeyConstraintByUnquotedName($name);
                }
            };
            $withoutForeignKeys->modifyTableByUnquotedName($new, $renameIndexes);
            $renamedKeys->modifyTableByUnquotedName($new, static function (TableEditor $editor) use ($renameIndexes, $foreignKeys): void {
                $renameIndexes($editor);
                foreach ($foreignKeys as $foreignKey) {
                    $editor->addForeignKeyConstraint($foreignKey);
                }
            });
        }

        $middle = $this->migrateTo($renamed, $withoutForeignKeys->create());
        $this->migrateTo($middle, $renamedKeys->create());
    }

    private function moveSuluRows(): void
    {
        foreach (self::SECURITY_CONTEXTS as $old => $new) {
            $this->update('se_permissions', 'context', $old, $new);
            $this->update('ac_activities', 'resourceSecurityContext', $old, $new);
            $this->update('tr_trash_items', 'resourceSecurityContext', $old, $new);
        }
        foreach (self::RESOURCE_KEYS as $old => $new) {
            $this->update('ac_activities', 'resourceKey', $old, $new);
            $this->update('tr_trash_items', 'resourceKey', $old, $new);
            $this->update('re_references', 'resourceKey', $old, $new);
        }
        $this->update('se_access_controls', 'entityClass', self::OLD_FORM_CLASS, Form::class);
    }

    /**
     * Sulu tables exist only where its bundles are installed.
     *
     * @param 'se_permissions'|'ac_activities'|'tr_trash_items'|'re_references'|'se_access_controls' $table
     * @param 'context'|'resourceSecurityContext'|'resourceKey'|'entityClass'                         $column
     */
    private function update(string $table, string $column, string $old, string $new): void
    {
        if ($this->hasTable($table)) {
            $this->addSql(\sprintf('UPDATE %1$s SET %2$s = ? WHERE %2$s = ?', $table, $column), [$new, $old]);
        }
    }

    private function fieldTypes(): void
    {
        foreach (self::FIELD_TYPES as $old => $new) {
            $this->addSql('UPDATE fw_fields SET type = ? WHERE type = ?', [$new, $old]);
        }
    }

    /**
     * Mail texts keep the variable chips the editor saved, under the attribute the editor reads now.
     */
    private function mailVariableChips(Schema $schema): void
    {
        foreach (array_keys(self::TABLES) as $name) {
            if (! $schema->hasTable($name)) {
                continue;
            }
            foreach ($schema->getTable($name)->getColumns() as $column) {
                if (! \in_array(Type::lookupName($column->getType()), [Types::STRING, Types::TEXT, Types::JSON], true)) {
                    continue;
                }
                $this->addSql(\sprintf(
                    'UPDATE %1$s SET %2$s = REPLACE(%2$s, ?, ?) WHERE %2$s LIKE ?',
                    $this->platform->quoteSingleIdentifier($name),
                    $this->platform->quoteSingleIdentifier($column->getObjectName()->toString()),
                ), [self::OLD_CHIP_ATTRIBUTE, self::CHIP_ATTRIBUTE, '%' . self::OLD_CHIP_ATTRIBUTE . '%']);
            }
        }
    }

    /**
     * Moves the payment modes to how visitors pay: `none` becomes `offline`, every mode that collected money
     * (`required`, `afterward` and the 0.4 `fixed`) becomes `online`.
     */
    private function paymentModes(): void
    {
        $this->addSql("UPDATE fw_form_payment_settings SET payment_mode = 'offline' WHERE payment_mode = 'none'");
        $this->addSql("UPDATE fw_form_payment_settings SET payment_mode = 'online' WHERE payment_mode <> 'offline'");
    }

    /**
     * A form with a handled submission was followed up in 0.5, so it keeps the handled state in its inbox.
     */
    private function followUpWhereHandled(): void
    {
        $this->addSql('UPDATE fw_forms SET follow_up = 1 WHERE EXISTS (SELECT 1 FROM fw_submission WHERE fw_submission.form_uuid = fw_forms.uuid AND fw_submission.handled_at IS NOT NULL)');
    }

    /**
     * A host that let `doctrine:schema:update` create the 0.6 tables before migrating also gets the empty 0.5 tables
     * of the baseline. They are dropped, children first; tables that hold rows stop the migration instead.
     */
    private function dropTablesOfAnEarlierBaseline(Schema $schema): bool
    {
        $tables = array_filter(self::BASELINE_TABLES_CHILDREN_FIRST, $schema->hasTable(...), \ARRAY_FILTER_USE_KEY);
        foreach ($tables as $table => $anyRow) {
            $this->abortIf(
                $this->connection->fetchOne($anyRow) !== false,
                \sprintf('%s holds rows while hive_forms exists; move them to the hive_* tables or drop it before migrating.', $table),
            );
        }
        foreach (array_keys($tables) as $table) {
            $this->addSql(\sprintf('DROP TABLE %s', $this->platform->quoteSingleIdentifier($table)));
        }

        return $tables !== [];
    }

    private function hasTable(string $table): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$table]);
    }

    /**
     * Adds the SQL that turns $from into $to and returns $to, the schema the next step starts from.
     */
    private function migrateTo(Schema $from, Schema $to): Schema
    {
        foreach (MigrationSchema::diffSql($this->connection->createSchemaManager(), $this->platform, $from, $to) as $sql) {
            $this->addSql($sql);
        }

        return $to;
    }

    /**
     * The charset and collation of a table the new one refers to, or MySQL rejects the foreign key (error 3780).
     *
     * @return array<string, mixed>
     */
    private function tableOptions(Table $like): array
    {
        $options = $this->connection->createSchemaManager()->createSchemaConfig()->getDefaultTableOptions();
        foreach (['charset', 'collation'] as $option) {
            if ($like->hasOption($option)) {
                $options[$option] = $like->getOption($option);
            }
        }

        return $options;
    }

    /**
     * The key's name on the renamed table: a generated name gets the hash of the new table, a bundle name its new
     * prefix, anything else (a host's own key) stays.
     *
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    private static function keyName(string $name, string $oldTable, string $newTable): string
    {
        $oldHash = strtoupper(dechex(crc32($oldTable)));
        foreach (self::GENERATED_KEY_PREFIXES as $prefix) {
            if (str_starts_with(strtoupper($name), $prefix . $oldHash)) {
                return $prefix . strtoupper(dechex(crc32($newTable))) . substr($name, \strlen($prefix . $oldHash));
            }
        }
        if (str_starts_with($name, 'fw_')) {
            return 'hive_' . substr($name, 3);
        }
        if (str_starts_with($name, 'IDX_FW_')) {
            return 'IDX_HIVE_' . substr($name, 7);
        }

        return $name;
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $referencedTable
     */
    private static function renamedForeignKey(ForeignKeyConstraint $foreignKey, string $name, string $referencedTable): ForeignKeyConstraint
    {
        return $foreignKey->edit()
            ->setUnquotedName($name)
            ->setUnquotedReferencedTableName($referencedTable)
            ->create();
    }
}
