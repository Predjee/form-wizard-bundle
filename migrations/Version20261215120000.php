<?php

declare(strict_types=1);

namespace Yiggle\Hive\Migrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * 0.5 to 0.6 in one migration, as every release ships at most one. In order:
 *
 * - Roles get the permissions per task they had through the forms and submissions permissions.
 * - The sent-mail log claims a notification before sending, and logs the admin mail on its own.
 * - Commerce: discount code series, orders with stored lines and a tax decision per line, tax rates, shop settings
 *   with VAT registrations outside the EU, who buys and where, the VAT number check, invoices, refunds and
 *   reservations; existing price fields get tax categories instead of Dutch rates.
 * - Form kinds and the items order lines reserve.
 * - Every `fw_*` table becomes `hive_*` with its keys, and the Sulu rows that name the bundle follow.
 *
 * Every step has its own guard, so a database that already has part of it (a host that added the schema itself, or a
 * run that failed halfway: MySQL does not roll back DDL) still finishes. Index and key names are the ones the ORM
 * mapping generates, so a fresh install and an upgrade end on the same schema.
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

    /**
     * The tax schemes an earlier 0.6 build stored, by the neutral scheme that replaced each.
     */
    public const array NEUTRAL_TAX_SCHEMES = [
        'domestic' => 'origin',
        'other_eu_country' => 'destination',
        'registered_non_eu' => 'destination',
        'outside_eu' => 'zero_rated',
    ];

    private const int VIEW = 64;

    private const int EDIT = 16;

    /**
     * New context => [existing context, permission bits taken over from it].
     */
    private const array TASK_GRANTS = [
        'yiggle.dynamic_form_wizard_integrations' => ['yiggle.dynamic_form_wizard', self::VIEW | self::EDIT],
        'yiggle.dynamic_form_wizard_payment' => ['yiggle.dynamic_form_wizard', self::VIEW | self::EDIT],
        'yiggle.dynamic_form_wizard_submissions_export' => ['yiggle.dynamic_form_wizard_submissions', self::VIEW],
        // Split off from payment, granted after it so every role keeps what payment gave it.
        'yiggle.dynamic_form_wizard_shop_settings' => ['yiggle.dynamic_form_wizard_payment', self::VIEW | self::EDIT],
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
                'tax_rate' => [
                    Types::STRING, [
                        'length' => 10,
                        'notnull' => false,
                    ]],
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
    private const array BUYER_ORDER_COLUMNS_SINCE_NEUTRAL = [
        'customer_tax_id' => self::BUYER_ORDER_COLUMNS['customer_tax_id'],
        'customer_subdivision' => self::BUYER_ORDER_COLUMNS['customer_subdivision'],
        'customer_postal_code' => self::BUYER_ORDER_COLUMNS['customer_postal_code'],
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
    private const array KIND_FORM_COLUMNS = [
        'kind' => [
            Types::STRING, [
                'length' => 64,
                'default' => 'form',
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
        'yiggle.dynamic_form_wizard_submissions_export' => 'yiggle.hive.submissions_export',
        'yiggle.dynamic_form_wizard_integrations' => 'yiggle.hive.integrations',
        'yiggle.dynamic_form_wizard_payment' => 'yiggle.hive.payment',
        'yiggle.dynamic_form_wizard_shop_settings' => 'yiggle.hive.shop_settings',
        'yiggle.dynamic_form_wizard_processing' => 'yiggle.hive.processing',
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array RESOURCE_KEYS = [
        'fw_forms' => 'hive_forms',
        'fw_submissions' => 'hive_submissions',
        'fw_discount_codes' => 'hive_discount_codes',
        'fw_discount_code_series' => 'hive_discount_code_series',
        'fw_shop_settings' => 'hive_shop_settings',
        'fw_invoices' => 'hive_invoices',
        'fw_failed_messages' => 'hive_failed_messages',
        'fw_unconfirmed_submissions' => 'hive_unconfirmed_submissions',
    ];

    /**
     * Per-form permissions name the form class, whose name changed. A host's own form class keeps its
     * name, so only the bundle's default class moves.
     *
     * @var array<non-empty-string, non-empty-string>
     */
    private const array FORM_CLASSES = [
        'Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm' => Form::class,
        'Yiggle\Hive\Form\Domain\Model\WizardForm' => Form::class,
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
            // A database that ran an earlier 0.6 build only needs the steps added since: payment modes, supply kinds,
            // the findings of the official rate check, VAT registrations outside the EU, neutral tax decisions, the
            // form class without its Wizard prefix, administrators' tax rates in parts per million, the seller's
            // subdivision and customers in neutral tax terms.
            $movedModes = $this->paymentModes('hive_form_payment_settings');
            $movedFormClass = $this->moveFormClasses();
            $withSupplyKinds = $this->supplyKinds($schema, 'hive_');
            $movedSalesRegions = $this->salesRegions();
            $movedTaxIdRoles = $this->taxIdRoles();
            $movedTaxSettings = $this->taxSettingKeys();
            $movedSnapshots = $this->snapshots(
                $schema->getTable('hive_order_lines')->hasColumn('tax_rate_basis_points'),
                ! $schema->getTable('hive_order_lines')->hasColumn('tax_name'),
            );
            $complete = $this->taxNames($this->neutralCustomers($this->sellerSubdivision($this->taxRatesInPpm($this->withoutEnabledColumn($this->formDefinitions($this->neutralTaxDecisions($this->vatRegistrationsOutsideEu($this->taxRateFindings($withSupplyKinds, 'hive_'), 'hive_'), 'hive_'), 'hive_'), 'hive_'), 'hive_'))));
            $this->skipIf(! $movedModes && ! $movedFormClass && ! $movedSalesRegions && ! $movedTaxIdRoles && ! $movedTaxSettings && ! $movedSnapshots && $complete === $schema, 'The database is already on 0.6.');

            return;
        }
        $this->abortIf(! $schema->hasTable('fw_forms'), 'fw_forms does not exist: earlier migrations have not run.');

        $this->grantPermissionsPerTask();
        foreach ([
            $this->discountCodeSeries(...),
            $this->twoPhaseMailLog(...),
            $this->orders(...),
            $this->taxDecisions(...),
            $this->shopSettings(...),
            $this->whoBuysAndWhere(...),
            $this->vatNumberCheck(...),
            $this->invoices(...),
            $this->refunds(...),
            $this->reservations(...),
            $this->formKinds(...),
            $this->orderLineItems(...),
            fn (Schema $schema): Schema => $this->supplyKinds($schema, 'fw_'),
            fn (Schema $schema): Schema => $this->taxRateFindings($schema, 'fw_'),
            fn (Schema $schema): Schema => $this->vatRegistrationsOutsideEu($schema, 'fw_'),
            fn (Schema $schema): Schema => $this->formDefinitions($schema, 'fw_'),
            fn (Schema $schema): Schema => $this->withoutEnabledColumn($schema, 'fw_'),
        ] as $step) {
            $schema = $step($schema);
        }
        $this->paymentModes('fw_form_payment_settings');
        $this->renameTables($schema);
        $this->moveSuluRows();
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
     * A tax decision or breakdown row as an earlier 0.6 build stored it on an invoice, with neutral names.
     *
     * @param array<mixed> $tax
     *
     * @return array<mixed>
     */
    public static function neutralTax(array $tax): array
    {
        if (! \array_key_exists('rateBasisPoints', $tax)) {
            return $tax;
        }

        $neutral = [];
        foreach ($tax as $key => $value) {
            match ($key) {
                'rateBasisPoints' => $neutral['ratePpm'] = \is_int($value) ? $value * 100 : $value,
                'country' => $neutral['jurisdiction'] = $value,
                'scheme' => $neutral['scheme'] = \is_string($value) ? (self::NEUTRAL_TAX_SCHEMES[$value] ?? $value) : $value,
                default => $neutral[$key] = $value,
            };
        }

        return $neutral;
    }

    /**
     * An invoice snapshot of an earlier 0.6 build with every change since applied: seller, customer, lines and tax rows.
     *
     * @param array<mixed> $lines
     * @param array<mixed> $rows
     *
     * @return array{mixed, mixed, mixed, mixed}
     */
    public static function invoiceSnapshot(mixed $seller, mixed $customer, array $lines, array $rows, bool $neutralTax, bool $taxNames): array
    {
        if ($neutralTax) {
            $lines = array_map(static fn (mixed $line): mixed => \is_array($line) && \is_array($line['tax'] ?? null) ? [
                ...$line,
                'tax' => self::neutralTax($line['tax']),
            ] : $line, $lines);
            $rows = array_map(static fn (mixed $row): mixed => \is_array($row) ? self::neutralTax($row) : $row, $rows);
        }
        if ($taxNames) {
            $seller = self::renamedKeys($seller, [
                'vatNumber' => 'taxNumber',
                'chargesVat' => 'chargesTax',
            ]);
            $customer = self::renamedKeys($customer, [
                'vatNumber' => 'taxId',
            ]);
            $lines = array_map(static fn (mixed $line): mixed => \is_array($line) && \is_array($line['tax'] ?? null) ? [
                ...$line,
                'tax' => [
                    ...$line['tax'],
                    'name' => 'vat',
                ],
            ] : $line, $lines);
            $rows = array_map(static fn (mixed $row): mixed => \is_array($row) ? [
                ...$row,
                'name' => 'vat',
            ] : $row, $rows);
        }

        return [$seller, $customer, self::minorKeys($lines), self::minorKeys($rows)];
    }

    /**
     * Only adds a row where a role has none for the context yet, so an administrator's own setting stays.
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
                    . ' WHERE source.context = :source AND (source.permissions & %2$d) <> 0'
                    . ' AND NOT EXISTS (SELECT 1 FROM se_permissions existing WHERE existing.idRoles = source.idRoles AND existing.context = :context)',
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
     * Guarded on the foreign key, its last part, so a run that failed halfway can still finish.
     */
    private function discountCodeSeries(Schema $schema): Schema
    {
        $codes = $schema->getTable('fw_discount_codes');
        if ($schema->hasTable('fw_discount_code_series') && $codes->hasForeignKey('FK_FA8C1D653438D164')) {
            return $schema;
        }

        // Taken from fw_discount_codes, not fw_forms: hosts that installed before v0.5.0-rc.3 have that one in the
        // server default collation.
        $to = $schema->hasTable('fw_discount_code_series') ? $schema : MigrationSchema::withTables($schema, [
            'fw_discount_code_series' => self::SERIES_TABLE,
        ], $this->tableOptions($codes));
        $missing = array_filter(self::CODE_COLUMNS, static fn (string $name): bool => ! $codes->hasColumn($name), \ARRAY_FILTER_USE_KEY);
        if ($missing !== []) {
            $to = MigrationSchema::withColumns($to, 'fw_discount_codes', $missing);
        }
        $to = MigrationSchema::withKeys($to, 'fw_discount_codes', $codes->hasIndex('IDX_FA8C1D653438D164') ? [] : [
            'IDX_FA8C1D653438D164' => ['series_uuid'],
        ], [
            'FK_FA8C1D653438D164' => ['series_uuid', 'fw_discount_code_series', 'uuid', 'CASCADE'],
        ]);

        return $this->migrateTo($schema, $to);
    }

    /**
     * Existing confirmations covered both mails, so each gets an admin mail entry sent at the same time.
     */
    private function twoPhaseMailLog(Schema $schema): Schema
    {
        if ($schema->getTable('fw_sent_notifications')->hasColumn('claimed_at')) {
            return $schema;
        }

        $withClaim = $this->migrateTo($schema, MigrationSchema::withColumns($schema, 'fw_sent_notifications', [
            'claimed_at' => [
                Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]],
        ]));
        $this->addSql('UPDATE fw_sent_notifications SET claimed_at = sent_at');
        $this->addSql("INSERT INTO fw_sent_notifications (submission_uuid, type, claimed_at, sent_at) SELECT submission_uuid, 'admin_notification', claimed_at, sent_at FROM fw_sent_notifications WHERE type = 'confirmation'");

        return $this->migrateTo($withClaim, $withClaim->edit()->modifyTableByUnquotedName('fw_sent_notifications', static function (TableEditor $editor): void {
            foreach ([
                'claimed_at' => true,
                'sent_at' => false,
            ] as $column => $notNull) {
                $editor->modifyColumnByUnquotedName($column, static function (ColumnEditor $columnEditor) use ($notNull): void {
                    $columnEditor->setNotNull($notNull);
                });
            }
        })->create());
    }

    private function orders(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_orders')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables($schema, self::ORDER_TABLES, $this->tableOptions($schema->getTable('fw_submission'))));
    }

    /**
     * Lines stored before were Dutch and domestic; price fields get tax categories instead of Dutch rates,
     * also inside a repeatable group. The bundle still reads the old values until 2.0.
     */
    private function taxDecisions(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_tax_rates')) {
            return $schema;
        }

        $withDecision = $this->migrateTo($schema, MigrationSchema::withColumns($schema, 'fw_order_lines', self::TAX_DECISION_COLUMNS));
        $this->addSql(<<<'SQL'
            UPDATE fw_order_lines SET
                tax_category = CASE tax_rate WHEN '21' THEN 'standard' WHEN '9' THEN 'reduced' WHEN '0' THEN 'zero' ELSE 'exempt' END,
                tax_rate_ppm = CASE tax_rate WHEN '21' THEN 210000 WHEN '9' THEN 90000 ELSE 0 END,
                tax_jurisdiction = 'NL',
                tax_scheme = CASE tax_rate WHEN 'exempt' THEN 'exempt' ELSE 'origin' END,
                tax_name = 'vat'
            WHERE tax_rate IS NOT NULL
            SQL);

        $to = $this->migrateTo($withDecision, MigrationSchema::withTables(
            MigrationSchema::withoutColumns($withDecision, 'fw_order_lines', ['tax_rate']),
            self::TAX_RATE_TABLES,
            $this->tableOptions($withDecision->getTable('fw_order_lines')),
        ));

        $rows = $this->connection->fetchAllAssociative("SELECT uuid, config FROM fw_fields WHERE config LIKE '%vatRate%' OR config LIKE '%pricesExcludeVat%'");
        foreach ($rows as $row) {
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

        return $to;
    }

    /**
     * Without a record the seller stays the Dutch seller charging VAT the bundle assumed before.
     */
    private function shopSettings(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_shop_settings')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables($schema, self::SHOP_SETTINGS_TABLES, $this->tableOptions($schema->getTable('fw_tax_rates'))));
    }

    /**
     * Existing forms keep selling to consumers in the seller's own country.
     */
    private function whoBuysAndWhere(Schema $schema): Schema
    {
        if ($schema->getTable('fw_form_payment_settings')->hasColumn('buyers')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'fw_form_payment_settings', self::BUYER_SETTINGS_COLUMNS),
            'fw_orders',
            self::BUYER_ORDER_COLUMNS,
        ));
    }

    /**
     * What a form sells and the seller's EU threshold. Existing forms sell admission and existing shops have not
     * answered the threshold, which counts as below it; existing order lines keep no supply kind, because they were
     * decided before it counted.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function supplyKinds(Schema $schema, string $prefix): Schema
    {
        $to = $schema;
        foreach (self::SUPPLY_KIND_COLUMNS as $table => $columns) {
            $missing = array_filter($columns, static fn (string $column): bool => ! $to->getTable($prefix . $table)->hasColumn($column), \ARRAY_FILTER_USE_KEY);
            if ($missing !== []) {
                $to = MigrationSchema::withColumns($to, $prefix . $table, $missing);
            }
        }

        $to = $to === $schema ? $schema : $this->migrateTo($schema, $to);

        // An earlier 0.6 build stored the threshold as "no"; unanswered is null now, so the shop settings ask it.
        if (! $to->getTable($prefix . 'shop_settings')->getColumn('above_eu_threshold')->getNotnull()) {
            return $to;
        }
        $to = $this->migrateTo($to, MigrationSchema::withNullableColumns($to, $prefix . 'shop_settings', ['above_eu_threshold']));
        $this->addSql(\sprintf('UPDATE %sshop_settings SET above_eu_threshold = NULL WHERE above_eu_threshold = 0', $prefix));

        return $to;
    }

    /**
     * The findings of the weekly check of the official rates; empty until the check runs.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function taxRateFindings(Schema $schema, string $prefix): Schema
    {
        if ($schema->hasTable($prefix . 'tax_rate_findings')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables(
            $schema,
            [
                $prefix . 'tax_rate_findings' => self::TAX_RATE_FINDINGS_TABLE,
            ],
            $this->tableOptions($schema->getTable($prefix . 'tax_rates')),
        ));
    }

    /**
     * An earlier 0.6 build stored EU names, a rate in basis points and a country; order lines and the invoices made
     * from them get the neutral scheme, the rate in parts per million and the jurisdiction.
     *
     * @param 'hive_' $prefix
     */
    private function neutralTaxDecisions(Schema $schema, string $prefix): Schema
    {
        if (! $schema->getTable($prefix . 'order_lines')->hasColumn('tax_rate_basis_points')) {
            return $schema;
        }

        $withNeutral = $this->migrateTo($schema, MigrationSchema::withColumns($schema, $prefix . 'order_lines', array_intersect_key(
            self::TAX_DECISION_COLUMNS,
            array_flip(['tax_rate_ppm', 'tax_jurisdiction']),
        )));
        $schemes = implode(' ', array_map(
            static fn (string $old, string $new): string => \sprintf("WHEN '%s' THEN '%s'", $old, $new),
            array_keys(self::NEUTRAL_TAX_SCHEMES),
            self::NEUTRAL_TAX_SCHEMES,
        ));
        $this->addSql(\sprintf(
            'UPDATE %sorder_lines SET tax_rate_ppm = tax_rate_basis_points * 100, tax_jurisdiction = tax_country, tax_scheme = CASE tax_scheme %s ELSE tax_scheme END',
            $prefix,
            $schemes,
        ));

        return $this->migrateTo($withNeutral, MigrationSchema::withoutColumns($withNeutral, $prefix . 'order_lines', ['tax_rate_basis_points', 'tax_country']));
    }

    /**
     * Every tax an earlier 0.6 build decided was EU VAT. Its order lines and invoices get that name, and the seller and
     * customer of its invoices, like the shop settings, a tax number and a tax status instead of VAT ones.
     */
    private function taxNames(Schema $schema): Schema
    {
        if ($schema->getTable('hive_order_lines')->hasColumn('tax_name')) {
            return $schema;
        }

        $withNames = $this->migrateTo($schema, MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'hive_order_lines', array_intersect_key(self::TAX_DECISION_COLUMNS, array_flip(['tax_name']))),
            'hive_shop_settings',
            [
                'tax_number' => [
                    Types::STRING, [
                        'length' => 20,
                        'notnull' => false,
                    ]],
                'charges_tax' => [Types::BOOLEAN, []],
            ],
        ));
        $this->addSql("UPDATE hive_order_lines SET tax_name = 'vat' WHERE tax_rate_ppm IS NOT NULL");
        $this->addSql('UPDATE hive_shop_settings SET tax_number = vat_number, charges_tax = charges_vat');

        return $this->migrateTo($withNames, MigrationSchema::withoutColumns($withNames, 'hive_shop_settings', ['vat_number', 'charges_vat']));
    }

    /**
     * @param array<string, string> $names old key => new key
     */
    private static function renamedKeys(mixed $data, array $names): mixed
    {
        if (! \is_array($data)) {
            return $data;
        }
        $renamed = [];
        foreach ($data as $key => $value) {
            $renamed[$names[$key] ?? $key] = $value;
        }

        return $renamed;
    }

    /**
     * Customers of an earlier 0.6 build had a VAT number and a VIES check; a number never given checked nothing.
     */
    private function neutralCustomers(Schema $schema): Schema
    {
        if (! $schema->getTable('hive_orders')->hasColumn('customer_vat_number')) {
            return $schema;
        }

        $withNeutral = $this->migrateTo($schema, MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'hive_orders', self::BUYER_ORDER_COLUMNS_SINCE_NEUTRAL),
            'hive_orders',
            self::VAT_CHECK_ORDER_COLUMNS,
        ));
        $this->addSql(<<<'SQL'
            UPDATE hive_orders SET
                customer_tax_id = customer_vat_number,
                customer_tax_id_check = CASE
                    WHEN customer_vat_number IS NULL THEN 'not_given'
                    WHEN customer_vat_number_check = 'confirmed' THEN 'verified'
                    WHEN customer_vat_number_check = 'pending' THEN 'unavailable'
                    ELSE 'format_only'
                END
            SQL);

        return $this->migrateTo($withNeutral, MigrationSchema::withoutColumns($withNeutral, 'hive_orders', ['customer_vat_number', 'customer_vat_number_check']));
    }

    /**
     * "Also in other EU countries" of an earlier 0.6 build became "Also abroad": whose tax applies is the regime's
     * decision. 0.5 did not ask where customers are.
     */
    private function salesRegions(): bool
    {
        $table = 'hive_form_payment_settings';
        $old = (int) $this->connection->fetchOne(\sprintf("SELECT COUNT(*) FROM %s WHERE sales_region = 'eu'", $table));
        $this->addSql(\sprintf("UPDATE %s SET sales_region = 'abroad' WHERE sales_region = 'eu'", $table));

        return $old > 0;
    }

    /**
     * The invoices and refunds an earlier 0.6 build stored, rewritten once with every change since: neutral tax
     * decisions, the tax's name and neutral seller and customer keys, and amounts named in minor units. Each row is read
     * before any step runs, so one step writes it.
     */
    private function snapshots(bool $neutralTax, bool $taxNames): bool
    {
        $moved = false;
        foreach ($this->connection->fetchAllAssociative('SELECT id, seller, customer, line_items, vat_breakdown FROM hive_invoices') as $invoice) {
            $decode = static fn (string $column): mixed => json_decode((string) $invoice[$column], true, flags: \JSON_THROW_ON_ERROR);
            $seller = $decode('seller');
            $customer = $decode('customer');
            $lines = (array) $decode('line_items');
            $rows = (array) $decode('vat_breakdown');
            $rewritten = self::invoiceSnapshot($seller, $customer, $lines, $rows, $neutralTax, $taxNames);
            if ($rewritten === [$decode('seller'), $decode('customer'), $decode('line_items'), $decode('vat_breakdown')]) {
                continue;
            }
            $this->addSql('UPDATE hive_invoices SET seller = ?, customer = ?, line_items = ?, vat_breakdown = ? WHERE id = ?', [
                ...array_map(static fn (mixed $value): string => json_encode($value, \JSON_THROW_ON_ERROR), $rewritten),
                $invoice['id'],
            ]);
            $moved = true;
        }
        foreach ($this->connection->fetchAllAssociative("SELECT id, line_items FROM hive_refunds WHERE line_items LIKE '%Cents\"%'") as $refund) {
            $this->addSql('UPDATE hive_refunds SET line_items = ? WHERE id = ?', [
                json_encode(self::minorKeys(json_decode((string) $refund['line_items'], true, flags: \JSON_THROW_ON_ERROR)), \JSON_THROW_ON_ERROR),
                $refund['id'],
            ]);
            $moved = true;
        }

        return $moved;
    }

    private static function minorKeys(mixed $data): mixed
    {
        if (! \is_array($data)) {
            return $data;
        }
        $renamed = [];
        foreach ($data as $key => $value) {
            $renamed[\is_string($key) ? (string) preg_replace('/Cents$/', 'Minor', $key) : $key] = self::minorKeys($value);
        }

        return $renamed;
    }

    /**
     * Price fields of an earlier 0.6 build kept their tax settings under `vatRate` and `pricesExcludeVat`.
     */
    private function taxSettingKeys(): bool
    {
        $moved = false;
        foreach ($this->connection->fetchAllAssociative("SELECT uuid, config FROM hive_fields WHERE config LIKE '%vatRate%' OR config LIKE '%pricesExcludeVat%'") as $field) {
            $config = json_decode((string) $field['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config)) {
                continue;
            }
            $rewritten = self::taxSettings($config);
            if ($rewritten !== $config) {
                $this->addSql('UPDATE hive_fields SET config = ? WHERE uuid = ?', [json_encode($rewritten, \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR), $field['uuid']]);
                $moved = true;
            }
        }

        return $moved;
    }

    /**
     * The field role "VAT number" of an earlier 0.6 build became "tax number"; 0.5 had no roles.
     */
    private function taxIdRoles(): bool
    {
        $moved = false;
        foreach ($this->connection->fetchAllAssociative("SELECT uuid, config FROM hive_fields WHERE config LIKE '%vat_number%'") as $field) {
            $config = json_decode((string) $field['config'], true, flags: \JSON_THROW_ON_ERROR);
            if (! \is_array($config) || ($config['role'] ?? null) !== 'vat_number') {
                continue;
            }
            $config['role'] = 'tax_id';
            $this->addSql('UPDATE hive_fields SET config = ? WHERE uuid = ?', [json_encode($config, \JSON_THROW_ON_ERROR), $field['uuid']]);
            $moved = true;
        }

        return $moved;
    }

    /**
     * A seller of an earlier 0.6 build was established in an EU country as a whole.
     */
    private function sellerSubdivision(Schema $schema): Schema
    {
        if ($schema->getTable('hive_shop_settings')->hasColumn('subdivision')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns($schema, 'hive_shop_settings', [
            'subdivision' => [
                Types::STRING, [
                    'length' => 3,
                    'notnull' => false,
                ]],
        ]));
    }

    /**
     * Administrators' rates of an earlier 0.6 build were stored in basis points.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function taxRatesInPpm(Schema $schema, string $prefix): Schema
    {
        if (! $schema->getTable($prefix . 'tax_rates')->hasColumn('rate_basis_points')) {
            return $schema;
        }

        $withPpm = $this->migrateTo($schema, MigrationSchema::withColumns($schema, $prefix . 'tax_rates', [
            'rate_ppm' => [Types::INTEGER, []],
        ]));
        $this->addSql(\sprintf('UPDATE %stax_rates SET rate_ppm = rate_basis_points * 100', $prefix));

        return $this->migrateTo($withPpm, MigrationSchema::withoutColumns($withPpm, $prefix . 'tax_rates', ['rate_basis_points']));
    }

    /**
     * Existing shops are registered nowhere outside the EU.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function vatRegistrationsOutsideEu(Schema $schema, string $prefix): Schema
    {
        if ($schema->getTable($prefix . 'shop_settings')->hasColumn('vat_registrations_outside_eu')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns($schema, $prefix . 'shop_settings', self::VAT_REGISTRATION_SHOP_COLUMNS));
    }

    /**
     * Off for existing shops.
     */
    private function vatNumberCheck(Schema $schema): Schema
    {
        if ($schema->getTable('fw_shop_settings')->hasColumn('check_vat_numbers')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'fw_shop_settings', self::VAT_CHECK_SHOP_COLUMNS),
            'fw_orders',
            self::VAT_CHECK_ORDER_COLUMNS,
        ));
    }

    /**
     * Off for existing forms.
     */
    private function invoices(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_invoices')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables(
            MigrationSchema::withColumns($schema, 'fw_form_payment_settings', self::INVOICE_SETTINGS_COLUMNS),
            self::INVOICE_TABLES,
            $this->tableOptions($schema->getTable('fw_orders')),
        ));
    }

    private function refunds(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_refunds')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables(
            MigrationSchema::withColumns($schema, 'fw_orders', self::REFUND_ORDER_COLUMNS),
            self::REFUND_TABLES,
            $this->tableOptions($schema->getTable('fw_orders')),
        ));
    }

    private function reservations(Schema $schema): Schema
    {
        if ($schema->hasTable('fw_reservations')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withTables(
            MigrationSchema::withColumns($schema, 'fw_refunds', self::RESERVATION_REFUND_COLUMNS),
            self::RESERVATION_TABLES,
            $this->tableOptions($schema->getTable('fw_submission')),
        ));
    }

    /**
     * Existing forms get the bundle's own kind `form` through the column default.
     */
    private function formKinds(Schema $schema): Schema
    {
        if ($schema->getTable('fw_forms')->hasColumn('kind')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns(
            MigrationSchema::withColumns($schema, 'fw_forms', self::KIND_FORM_COLUMNS),
            'fw_steps',
            self::KIND_STEP_COLUMNS,
        ));
    }

    private function orderLineItems(Schema $schema): Schema
    {
        if ($schema->getTable('fw_order_lines')->hasColumn('item_reference')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withColumns($schema, 'fw_order_lines', self::LINE_ITEM_COLUMNS));
    }

    /**
     * Renames the tables, then their keys in two steps: drop the foreign keys and rename the indexes, then add
     * the foreign keys under their new names. Doctrine matches foreign keys by definition, not name, so one diff would
     * not rename them.
     */
    /**
     * The form's enabled flag had no effect since the published status replaced it; nothing reads it.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function withoutEnabledColumn(Schema $schema, string $prefix): Schema
    {
        if (! $schema->getTable($prefix . 'forms')->hasColumn('enabled')) {
            return $schema;
        }

        return $this->migrateTo($schema, MigrationSchema::withoutColumns($schema, $prefix . 'forms', ['enabled']));
    }

    /**
     * Every submission refers to the steps and questions it was answered against. Those of submissions placed before
     * are rebuilt from the form as it is now and marked as reconstructed.
     *
     * @param 'fw_'|'hive_' $prefix
     */
    private function formDefinitions(Schema $schema, string $prefix): Schema
    {
        if ($schema->hasTable('hive_form_definitions')) {
            return $schema;
        }

        $to = MigrationSchema::withTables($schema, [
            'hive_form_definitions' => self::FORM_DEFINITIONS_TABLE,
        ], $this->tableOptions($schema->getTable($prefix . 'submission')));
        $to = MigrationSchema::withColumns($to, $prefix . 'submission', [
            'definition_hash' => [
                Types::STRING, [
                    'length' => 64,
                    'notnull' => false,
                ]],
        ]);
        $to = MigrationSchema::withKeys($to, $prefix . 'submission', [
            'IDX_1C659CC44069D6C' => ['definition_hash'],
        ], [
            'FK_1C659CC44069D6C' => ['definition_hash', 'hive_form_definitions', 'hash', 'RESTRICT'],
        ]);
        $to = $this->migrateTo($schema, $to);

        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach ($this->connection->fetchFirstColumn(\sprintf('SELECT DISTINCT form_uuid FROM %ssubmission', $prefix)) as $formUuid) {
            $definition = FormDefinition::fromArray([
                'formUuid' => (string) $formUuid,
                'steps' => $this->stepDefinitions($prefix, (string) $formUuid),
            ]);
            $this->addSql('INSERT INTO hive_form_definitions (hash, form_uuid, definition, reconstructed, created_at) VALUES (?, ?, ?, 1, ?)', [
                $definition->hash(),
                $definition->formUuid,
                json_encode($definition->toArray(), \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR),
                $now,
            ]);
            $this->addSql(\sprintf('UPDATE %ssubmission SET definition_hash = ? WHERE form_uuid = ?', $prefix), [$definition->hash(), $definition->formUuid]);
        }

        return $to;
    }

    /**
     * The steps of a form with their questions, in the format of FormDefinition::toArray(), from the tables as they are
     * before this migration's own changes run.
     *
     * @param 'fw_'|'hive_' $prefix
     *
     * @return list<array<string, mixed>>
     */
    private function stepDefinitions(string $prefix, string $formUuid): array
    {
        // Columns an earlier step of this migration adds are missing still on a 0.5 database, so the step reads all.
        $steps = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %ssteps WHERE form_uuid = ? ORDER BY position, uuid', $prefix), [$formUuid]);

        $definitions = [];
        foreach ($steps as $step) {
            $fields = [];
            foreach ($this->connection->fetchAllAssociative(\sprintf(
                'SELECT sf.uuid, sf.required, sf.width, sf.include_in_admin_mail, sf.include_in_customer_mail, sf.base_price, sf.conditions, f.name, f.label, f.type, f.config FROM %1$sstep_fields sf JOIN %1$sfields f ON f.uuid = sf.field_uuid WHERE sf.step_uuid = ? ORDER BY sf.position, sf.uuid',
                $prefix,
            ), [$step['uuid']]) as $field) {
                $config = json_decode((string) ($field['config'] ?? '[]'), true, flags: \JSON_THROW_ON_ERROR);
                $fields[] = [
                    'uuid' => $field['uuid'],
                    'name' => $field['name'],
                    'label' => $field['label'],
                    'type' => $field['type'],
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
                'kindStep' => $step['kind_step'] ?? null,
                'conditions' => self::conditions($step['conditions'] ?? null),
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
        $this->moveFormClasses();
    }

    /**
     * @return bool whether any per-form permission still named an old form class
     */
    private function moveFormClasses(): bool
    {
        if (! $this->hasTable('se_access_controls')) {
            return false;
        }
        $old = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM se_access_controls WHERE entityClass IN (?)',
            [array_keys(self::FORM_CLASSES)],
            [ArrayParameterType::STRING],
        );
        foreach (self::FORM_CLASSES as $oldClass => $newClass) {
            $this->update('se_access_controls', 'entityClass', $oldClass, $newClass);
        }

        return $old > 0;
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

    /**
     * Moves the payment modes to how visitors pay: `none` becomes `offline`, every mode that collected money
     * (`required`, `afterward` and the 0.4 `fixed`) becomes `online`.
     *
     * @param 'fw_form_payment_settings'|'hive_form_payment_settings' $table
     * @return bool whether any row still had an old mode
     */
    private function paymentModes(string $table): bool
    {
        if (! $this->hasTable($table)) {
            return false;
        }
        $old = (int) $this->connection->fetchOne(\sprintf("SELECT COUNT(*) FROM %s WHERE payment_mode NOT IN ('offline', 'online')", $table));
        $this->addSql(\sprintf("UPDATE %s SET payment_mode = 'offline' WHERE payment_mode = 'none'", $table));
        $this->addSql(\sprintf("UPDATE %s SET payment_mode = 'online' WHERE payment_mode NOT IN ('offline', 'online')", $table));

        return $old > 0;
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
