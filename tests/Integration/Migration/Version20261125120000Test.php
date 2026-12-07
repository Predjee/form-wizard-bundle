<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\FormWizardBundle\Migrations\Version20260401000000;
use Yiggle\FormWizardBundle\Migrations\Version20261125120000;
use Yiggle\FormWizardBundle\Migrations\Version20261203120000;
use Yiggle\FormWizardBundle\Migrations\Version20261204120000;
use Yiggle\FormWizardBundle\Migrations\Version20261205120000;
use Yiggle\FormWizardBundle\Migrations\Version20261206120000;
use Yiggle\FormWizardBundle\Migrations\Version20261207120000;
use Yiggle\FormWizardBundle\Migrations\Version20261208120000;
use Yiggle\FormWizardBundle\Migrations\Version20261209120000;
use Yiggle\FormWizardBundle\Migrations\Version20261210120000;
use Yiggle\FormWizardBundle\Migrations\Version20261211120000;
use Yiggle\FormWizardBundle\Migrations\Version20261212120000;
use Yiggle\FormWizardBundle\Migrations\Version20261213120000;
use Yiggle\FormWizardBundle\Migrations\Version20261214120000;
use Yiggle\Hive\Migrations\Version20261215120000;
use Yiggle\Hive\Tests\Kernel\IsolatedKernel;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;

require_once __DIR__ . '/../../../migrations/Version20260401000000.php';
require_once __DIR__ . '/../../../migrations/Version20261125120000.php';
require_once __DIR__ . '/../../../migrations/Version20261203120000.php';
require_once __DIR__ . '/../../../migrations/Version20261204120000.php';
require_once __DIR__ . '/../../../migrations/Version20261205120000.php';
require_once __DIR__ . '/../../../migrations/Version20261206120000.php';
require_once __DIR__ . '/../../../migrations/Version20261207120000.php';
require_once __DIR__ . '/../../../migrations/Version20261208120000.php';
require_once __DIR__ . '/../../../migrations/Version20261209120000.php';
require_once __DIR__ . '/../../../migrations/Version20261210120000.php';
require_once __DIR__ . '/../../../migrations/Version20261211120000.php';
require_once __DIR__ . '/../../../migrations/Version20261212120000.php';
require_once __DIR__ . '/../../../migrations/Version20261213120000.php';
require_once __DIR__ . '/../../../migrations/Version20261214120000.php';
require_once __DIR__ . '/../../../migrations/Version20261215120000.php';

/**
 * The upgrade migration from v0.4.2 to 0.5.0 (FW-800b), on SQLite: data moves, camelCase hosts, re-runs.
 */
final class Version20261125120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->execute(new Version20260401000000($this->connection, new NullLogger()));
    }

    public function testUpMapsEveryOldStatusAndCopiesPaymentAttempts(): void
    {
        $this->addPaymentTimestampColumns();
        $this->seed(withPaymentTimestamps: true);

        $this->upgrade();

        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'awaiting_payment',
            'failed' => 'awaiting_payment',
            'free' => 'completed',
            'open' => 'awaiting_payment',
            'pending-free' => 'submitted',
            'refunded' => 'completed',
        ], $this->column('SELECT uuid, status FROM fw_submission ORDER BY uuid'));
        self::assertSame([
            'cancelled' => 'cancelled',
            'completed' => 'completed',
            'expired' => 'expired',
            'failed' => 'failed',
            'open' => 'open',
            'refunded' => 'refunded',
        ], $this->column('SELECT submission_uuid, status FROM fw_submission_payment ORDER BY submission_uuid'));

        self::assertSame([
            'provider_reference' => 'tr_completed',
            'provider' => 'mollie',
            'amount_cents' => 1250,
            'started_at' => '2026-01-01 10:01:00',
            'paid_at' => '2026-01-01 10:02:00',
        ], $this->connection->fetchAssociative("SELECT provider_reference, provider, amount_cents, started_at, paid_at FROM fw_submission_payment WHERE submission_uuid = 'completed'"));
        self::assertSame([
            'completed_at' => '2026-01-01 10:02:00',
            'return_url' => 'https://example.test/form',
            'hold_started_at' => '2026-01-01 10:01:00',
        ], $this->connection->fetchAssociative("SELECT completed_at, return_url, hold_started_at FROM fw_submission WHERE uuid = 'completed'"));
        self::assertSame('2026-01-01 10:00:00', $this->connection->fetchOne("SELECT completed_at FROM fw_submission WHERE uuid = 'free'"));
        self::assertNull($this->connection->fetchOne("SELECT hold_started_at FROM fw_submission WHERE uuid = 'free'"));
    }

    public function testSchemaWithoutPaymentTimestampsIsMigrated(): void
    {
        $this->seed(withPaymentTimestamps: false);

        $this->upgrade();

        self::assertSame([
            'created_at' => '2026-01-01 10:00:00',
            'started_at' => null,
            'paid_at' => null,
        ], $this->connection->fetchAssociative("SELECT created_at, started_at, paid_at FROM fw_submission_payment WHERE submission_uuid = 'completed'"));
        self::assertSame('2026-01-01 10:00:00', $this->connection->fetchOne("SELECT completed_at FROM fw_submission WHERE uuid = 'completed'"));
    }

    public function testPaymentSetupMovesToSettingsAndNewFormFlagsKeepV042Behaviour(): void
    {
        $this->seed(withPaymentTimestamps: false);

        $this->upgrade();

        self::assertSame([
            'form_uuid' => 'form',
            'payment_mode' => 'fixed',
            'payment_provider' => 'mollie',
            'currency' => 'EUR',
            'fixed_amount' => 12.5, // SQLite numeric affinity; MySQL returns '12.50'
            'discount_codes_enabled' => 0,
            'show_receipt' => 1,
        ], $this->connection->fetchAssociative('SELECT form_uuid, payment_mode, payment_provider, currency, fixed_amount, discount_codes_enabled, show_receipt FROM fw_form_payment_settings'));
        self::assertSame([
            'published' => 1,
            'include_form_copy_in_admin_mail' => 1,
            'captcha_enabled' => 0,
        ], $this->connection->fetchAssociative('SELECT published, include_form_copy_in_admin_mail, captcha_enabled FROM fw_forms'));
    }

    public function testResultMatchesTheOrmMapping(): void
    {
        $this->upgrade();

        self::assertSame($this->mappedColumns(), $this->databaseColumnsAfterLaterMigrations());
    }

    public function testCamelCaseColumnsOfTheDefaultNamingStrategyAreRenamed(): void
    {
        foreach ([
            'fw_forms' => [
                'show_receipt' => 'showReceipt',
                'payment_mode' => 'paymentMode',
                'render_variant' => 'renderVariant',
            ],
            'fw_submission' => [
                'created_at' => 'createdAt',
                'payment_reference' => 'paymentReference',
                'return_url_signed' => 'returnUrlSigned',
            ],
        ] as $table => $columns) {
            foreach ($columns as $snakeCase => $camelCase) {
                $this->connection->executeStatement(\sprintf('ALTER TABLE %s RENAME COLUMN %s TO %s', $table, $snakeCase, $camelCase));
            }
        }
        $this->connection->insert('fw_forms', $this->form() + [
            'showReceipt' => 1,
            'paymentMode' => 'fixed',
            'renderVariant' => 'default',
        ]);
        $this->connection->insert('fw_submission', [
            'uuid' => 'open',
            'form_uuid' => 'form',
            'data' => '{}',
            'createdAt' => '2026-01-01 10:00:00',
            'status' => 'open',
            'total_amount_cents' => 1250,
            'currency' => 'EUR',
            'paymentReference' => 'tr_open',
            'returnUrlSigned' => 'https://example.test/form',
        ]);

        $this->upgrade();

        self::assertSame($this->mappedColumns(), $this->databaseColumnsAfterLaterMigrations());
        self::assertSame('tr_open', $this->connection->fetchOne('SELECT provider_reference FROM hive_submission_payment'));
        self::assertSame('https://example.test/form', $this->connection->fetchOne('SELECT return_url FROM hive_submission'));
        self::assertSame('fixed', $this->connection->fetchOne('SELECT payment_mode FROM hive_form_payment_settings'));
    }

    public function testRunningOnTheUpgradedSchemaIsSkipped(): void
    {
        $this->upgrade();

        $this->expectException(SkipMigration::class);
        $this->upgrade();
    }

    /**
     * Later schema migrations add what the mapping holds today.
     *
     * @return array<string, list<string>>
     */
    private function databaseColumnsAfterLaterMigrations(): array
    {
        $this->execute(new Version20261203120000($this->connection, new NullLogger()));
        $this->execute(new Version20261204120000($this->connection, new NullLogger()));
        $this->execute(new Version20261205120000($this->connection, new NullLogger()));
        $this->execute(new Version20261206120000($this->connection, new NullLogger()));
        $this->execute(new Version20261207120000($this->connection, new NullLogger()));
        $this->execute(new Version20261208120000($this->connection, new NullLogger()));
        $this->execute(new Version20261209120000($this->connection, new NullLogger()));
        $this->execute(new Version20261210120000($this->connection, new NullLogger()));
        $this->execute(new Version20261211120000($this->connection, new NullLogger()));
        $this->execute(new Version20261212120000($this->connection, new NullLogger()));
        $this->execute(new Version20261213120000($this->connection, new NullLogger()));
        $this->execute(new Version20261214120000($this->connection, new NullLogger()));
        $this->execute(new Version20261215120000($this->connection, new NullLogger()));

        return $this->databaseColumns();
    }

    private function upgrade(): void
    {
        $this->execute(new Version20261125120000($this->connection, new NullLogger()));
    }

    private function execute(AbstractMigration $migration): void
    {
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    /**
     * Columns some pre-0.5 hosts added themselves; the migration must carry them over when present.
     */
    private function addPaymentTimestampColumns(): void
    {
        $this->connection->executeStatement('ALTER TABLE fw_submission ADD payment_started_at DATETIME DEFAULT NULL');
        $this->connection->executeStatement('ALTER TABLE fw_submission ADD paid_at DATETIME DEFAULT NULL');
    }

    /**
     * One form with a payment setup, one submission per old payment status, plus free submissions.
     */
    private function seed(bool $withPaymentTimestamps): void
    {
        $this->connection->insert('fw_forms', $this->form() + [
            'show_receipt' => 1,
            'payment_mode' => 'fixed',
            'payment_provider' => 'mollie',
            'fixed_amount' => 12.5, // SQLite numeric affinity; MySQL returns '12.50'
            'render_variant' => 'default',
        ]);

        $rows = [
            // uuid => [status, amount, reference]
            'free' => ['completed', 0, null],
            'pending-free' => ['pending', null, null],
            'open' => ['open', 1250, 'tr_open'],
            'completed' => ['completed', 1250, 'tr_completed'],
            'refunded' => ['refunded', 1250, 'tr_refunded'],
            'failed' => ['failed', 1250, 'tr_failed'],
            'expired' => ['expired', 1250, 'tr_expired'],
            'cancelled' => ['cancelled', 1250, 'tr_cancelled'],
        ];
        foreach ($rows as $uuid => [$status, $amount, $reference]) {
            $row = [
                'uuid' => $uuid,
                'form_uuid' => 'form',
                'data' => '{}',
                'created_at' => '2026-01-01 10:00:00',
                'status' => $status,
                'total_amount_cents' => $amount,
                'currency' => 'EUR',
                'payment_reference' => $reference,
                'provider' => $reference !== null ? 'mollie' : null,
                'return_url_signed' => 'https://example.test/form',
            ];
            if ($withPaymentTimestamps) {
                $row['payment_started_at'] = $reference !== null && $status !== 'open' ? '2026-01-01 10:01:00' : null;
                $row['paid_at'] = \in_array($uuid, ['completed', 'refunded'], true) ? '2026-01-01 10:02:00' : null;
            }
            $this->connection->insert('fw_submission', $row);
        }
    }

    /**
     * fw_forms columns without a default in v0.4.2, except the ones each test sets itself.
     *
     * @return array<string, mixed>
     */
    private function form(): array
    {
        return [
            'uuid' => 'form',
            'title' => 'Form',
            'enabled' => 1,
            'show_summary' => 0,
            'disable_admin_mails' => 0,
            'disable_customer_mails' => 0,
            'include_form_copy_in_customer_mail' => 0,
            'revision' => 1,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function column(string $sql): array
    {
        /** @var array<string, string> */
        return $this->connection->fetchAllKeyValue($sql);
    }

    /**
     * @return array<string, list<string>> table => sorted "column [NULL]"
     */
    private function databaseColumns(): array
    {
        $tables = [];
        foreach ($this->connection->createSchemaManager()->introspectSchema()->getTables() as $table) {
            if (str_starts_with($table->getObjectName()->toString(), 'hive_')) {
                $tables[$table->getObjectName()->toString()] = self::describe($table->getColumns());
            }
        }
        ksort($tables);

        return $tables;
    }

    /**
     * @return array<string, list<string>>
     */
    private function mappedColumns(): array
    {
        return IsolatedKernel::run(new MinimalTestKernel('test', false), static function (KernelInterface $kernel): array {
            $em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            $tables = [];
            foreach (new SchemaTool($em)->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata())->getTables() as $table) {
                if (str_starts_with($table->getObjectName()->toString(), 'hive_')) {
                    $tables[$table->getObjectName()->toString()] = self::describe($table->getColumns());
                }
            }
            ksort($tables);

            return $tables;
        });
    }

    /**
     * Name and nullability only: SQLite introspection does not round-trip every Doctrine type.
     *
     * @param list<Column> $columns
     *
     * @return list<string>
     */
    private static function describe(array $columns): array
    {
        $described = array_map(static fn (Column $column): string => $column->getObjectName()->toString() . ($column->getNotnull() ? '' : ' NULL'), $columns);
        sort($described);

        return $described;
    }
}
