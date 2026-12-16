<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\Hive\Migrations\Version20270101120000;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

require_once __DIR__ . '/../../../migrations/Version20270101120000.php';

/**
 * The 0.6 to 0.7 migration on a filled SQLite 0.6 database: who buys and where move to the shop, what a form sold
 * moves to its price fields.
 */
final class Version20270101120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        MigrationDatabase::baseline($this->connection);
        MigrationDatabase::upgrade($this->connection, until: Version20270101120000::class);
        $this->seed();
    }

    public function testTheAnswersMostFormsGiveMoveToTheShopAndTheOthersStayTheFormsOwn(): void
    {
        $this->migrate();

        self::assertSame(['consumers_and_businesses', 'abroad'], array_values((array) $this->connection->fetchAssociative('SELECT buyers, sales_region FROM hive_shop_settings')));
        self::assertSame([
            'a' => [null, null],
            'b' => [null, null],
            'c' => ['consumers', 'home_country'],
        ], array_map(
            static fn (array $row): array => [$row['buyers'], $row['sales_region']],
            array_column($this->connection->fetchAllAssociative('SELECT form_uuid, buyers, sales_region FROM hive_form_payment_settings ORDER BY form_uuid'), null, 'form_uuid'),
        ));
    }

    public function testWithoutShopSettingsFormsThatSellToConsumersAtHomeFollowTheDefaults(): void
    {
        $this->connection->executeStatement('DELETE FROM hive_shop_settings');

        $this->migrate();

        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM hive_shop_settings'));
        self::assertSame(
            [
                'a' => 'abroad',
                'b' => 'abroad',
                'c' => null,
            ],
            $this->connection->fetchAllKeyValue('SELECT form_uuid, sales_region FROM hive_form_payment_settings ORDER BY form_uuid'),
        );
    }

    public function testWhatAFormSoldLandsOnItsPriceFieldsOnly(): void
    {
        $this->migrate();

        self::assertSame([
            'a-price' => [
                'taxCategory' => 'standard',
            ],
            'c-group' => [
                'rowFields' => [[
                    'taxCategory' => 'reduced',
                    'supplyKind' => 'digital',
                ], [
                    'type' => 'text',
                ]],
            ],
            'c-own' => [
                'taxCategory' => 'standard',
                'supplyKind' => 'service',
            ],
            'c-price' => [
                'taxCategory' => 'standard',
                'supplyKind' => 'digital',
            ],
            'c-source' => [
                'optionSource' => 'downloads',
                'supplyKind' => 'digital',
            ],
            'c-text' => [
                'placeholder' => 'Name',
            ],
        ], array_map(
            static fn (string $config): mixed => json_decode($config, true, flags: \JSON_THROW_ON_ERROR),
            $this->connection->fetchAllKeyValue('SELECT uuid, config FROM hive_fields ORDER BY uuid'),
        ));
        self::assertFalse($this->connection->createSchemaManager()->introspectTableByUnquotedName('hive_form_payment_settings')->hasColumn('supply_kind'));
    }

    public function testASecondRunIsSkipped(): void
    {
        $this->migrate();

        $this->expectException(SkipMigration::class);
        $this->migrate();
    }

    private function migrate(): void
    {
        $migration = new Version20270101120000($this->connection, new NullLogger());
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    private function seed(): void
    {
        $this->connection->insert('hive_shop_settings', [
            'id' => 1,
            'country' => 'NL',
            'payment_term_days' => 14,
            'charges_tax' => 1,
            'invoice_prefix' => '',
            'invoice_number_with_year' => 1,
            'invoice_number_digits' => 5,
            'updated_at' => '2026-12-01 10:00:00',
        ]);
        foreach ([
            'a' => ['consumers_and_businesses', 'abroad', 'admission'],
            'b' => ['consumers_and_businesses', 'abroad', 'admission'],
            'c' => ['consumers', 'home_country', 'digital'],
        ] as $form => [$buyers, $region, $kind]) {
            $this->connection->insert('hive_forms', [
                'uuid' => $form,
                'title' => strtoupper($form),
                'show_summary' => 1,
                'disable_admin_mails' => 0,
                'disable_customer_mails' => 0,
                'include_form_copy_in_customer_mail' => 0,
                'revision' => 1,
                'render_variant' => 'default',
            ]);
            $this->connection->insert('hive_form_payment_settings', [
                'form_uuid' => $form,
                'payment_mode' => 'offline',
                'currency' => 'EUR',
                'discount_codes_enabled' => 0,
                'show_receipt' => 0,
                'buyers' => $buyers,
                'sales_region' => $region,
                'invoice_mode' => 'off',
                'supply_kind' => $kind,
            ]);
            $this->connection->insert('hive_steps', [
                'uuid' => 'step-' . $form,
                'title' => 'Step',
                'position' => 0,
                'step_instruction' => '',
                'form_uuid' => $form,
            ]);
        }
        foreach ([
            'a-price' => [
                'a', [
                    'taxCategory' => 'standard',
                ]],
            'c-price' => [
                'c', [
                    'taxCategory' => 'standard',
                ]],
            'c-text' => [
                'c', [
                    'placeholder' => 'Name',
                ]],
            'c-group' => [
                'c', [
                    'rowFields' => [[
                        'taxCategory' => 'reduced',
                    ], [
                        'type' => 'text',
                    ]],
                ]],
            'c-source' => [
                'c', [
                    'optionSource' => 'downloads',
                ]],
            'c-own' => [
                'c', [
                    'taxCategory' => 'standard',
                    'supplyKind' => 'service',
                ]],
        ] as $uuid => [$form, $config]) {
            $this->connection->insert('hive_fields', [
                'uuid' => $uuid,
                'name' => $uuid,
                'label' => $uuid,
                'type' => 'text',
                'config' => json_encode($config, \JSON_THROW_ON_ERROR),
            ]);
            $this->connection->insert('hive_step_fields', [
                'uuid' => 'link-' . $uuid,
                'position' => 0,
                'required' => 0,
                'include_in_admin_mail' => 1,
                'include_in_customer_mail' => 1,
                'width' => 12,
                'step_uuid' => 'step-' . $form,
                'field_uuid' => $uuid,
            ]);
        }
    }
}
