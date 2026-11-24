<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261124000000;

require_once __DIR__ . '/../../../migrations/Version20261124000000.php';

final class Version20261124000000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
    }

    public function testUpMapsEveryOldStatusAndCopiesPaymentAttempts(): void
    {
        $this->createOldSchema(withPaymentTimestamps: true);
        $this->seedEveryOldStatus(withPaymentTimestamps: true);

        $this->migrate('up');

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

        $paid = $this->connection->fetchAssociative("SELECT * FROM fw_submission_payment WHERE submission_uuid = 'completed'");
        self::assertIsArray($paid);
        self::assertSame('tr_completed', $paid['provider_reference']);
        self::assertSame('mollie', $paid['provider']);
        self::assertSame(1250, (int) $paid['amount_cents']);
        self::assertSame('2026-01-01 10:01:00', $paid['started_at']);
        self::assertSame('2026-01-01 10:02:00', $paid['paid_at']);

        $completed = $this->connection->fetchAssociative("SELECT completed_at, return_url FROM fw_submission WHERE uuid = 'completed'");
        self::assertSame([
            'completed_at' => '2026-01-01 10:02:00',
            'return_url' => 'https://example.test/form',
        ], $completed);
        self::assertSame('2026-01-01 10:00:00', $this->connection->fetchOne("SELECT completed_at FROM fw_submission WHERE uuid = 'free'"));
        self::assertNull($this->connection->fetchOne("SELECT completed_at FROM fw_submission WHERE uuid = 'open'"));

        $columns = array_keys($this->connection->createSchemaManager()->introspectTableColumnsByUnquotedName('fw_submission'));
        foreach (['payment_reference', 'provider', 'return_url_signed', 'payment_started_at', 'paid_at'] as $removed) {
            self::assertNotContains($removed, $columns);
        }
    }

    public function testDownRestoresTheOldStatusesAndColumns(): void
    {
        $this->createOldSchema(withPaymentTimestamps: true);
        $this->seedEveryOldStatus(withPaymentTimestamps: true);
        $before = $this->column('SELECT uuid, status FROM fw_submission ORDER BY uuid');
        $before['pending-free'] = 'pending';

        $this->migrate('up');
        $this->migrate('down');

        self::assertSame($before, $this->column('SELECT uuid, status FROM fw_submission ORDER BY uuid'));
        self::assertSame('tr_completed', $this->connection->fetchOne("SELECT payment_reference FROM fw_submission WHERE uuid = 'completed'"));
        self::assertSame('2026-01-01 10:02:00', $this->connection->fetchOne("SELECT paid_at FROM fw_submission WHERE uuid = 'completed'"));
        self::assertSame('https://example.test/form', $this->connection->fetchOne("SELECT return_url_signed FROM fw_submission WHERE uuid = 'completed'"));
        self::assertFalse($this->connection->createSchemaManager()->tablesExist(['fw_submission_payment']));
    }

    public function testSchemaWithoutPaymentTimestampsIsMigrated(): void
    {
        $this->createOldSchema(withPaymentTimestamps: false);
        $this->seedEveryOldStatus(withPaymentTimestamps: false);

        $this->migrate('up');

        self::assertSame('completed', $this->connection->fetchOne("SELECT status FROM fw_submission WHERE uuid = 'completed'"));
        self::assertSame([
            'created_at' => '2026-01-01 10:00:00',
            'started_at' => null,
            'paid_at' => null,
        ], $this->connection->fetchAssociative("SELECT created_at, started_at, paid_at FROM fw_submission_payment WHERE submission_uuid = 'completed'"));
        self::assertSame('2026-01-01 10:00:00', $this->connection->fetchOne("SELECT completed_at FROM fw_submission WHERE uuid = 'completed'"));
    }

    private function migrate(string $direction): void
    {
        $migration = new Version20261124000000($this->connection, new NullLogger());
        $schema = $this->connection->createSchemaManager()->introspectSchema();
        $direction === 'up' ? $migration->up($schema) : $migration->down($schema);

        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }

    private function createOldSchema(bool $withPaymentTimestamps): void
    {
        $schema = new Schema();
        $forms = $schema->createTable('fw_form');
        $forms->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $forms->setPrimaryKey(['uuid']);

        $submissions = $schema->createTable('fw_submission');
        $submissions->addColumn('uuid', Types::STRING, [
            'length' => 36,
        ]);
        $submissions->addColumn('form_uuid', Types::STRING, [
            'length' => 36,
        ]);
        $submissions->addColumn('data', Types::JSON);
        $submissions->addColumn('created_at', Types::DATETIME_IMMUTABLE);
        $submissions->addColumn('status', Types::STRING, [
            'length' => 20,
        ]);
        $submissions->addColumn('total_amount_cents', Types::INTEGER, [
            'notnull' => false,
        ]);
        $submissions->addColumn('currency', Types::STRING, [
            'length' => 3,
            'default' => 'EUR',
        ]);
        $submissions->addColumn('payment_reference', Types::STRING, [
            'length' => 255,
            'notnull' => false,
        ]);
        $submissions->addColumn('provider', Types::STRING, [
            'length' => 50,
            'notnull' => false,
        ]);
        $submissions->addColumn('return_url_signed', Types::STRING, [
            'length' => 2048,
            'notnull' => false,
        ]);
        if ($withPaymentTimestamps) {
            $submissions->addColumn('payment_started_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]);
            $submissions->addColumn('paid_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => false,
            ]);
        }
        $submissions->setPrimaryKey(['uuid']);
        $submissions->addForeignKeyConstraint('fw_form', ['form_uuid'], ['uuid'], [
            'onDelete' => 'CASCADE',
        ]);

        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    /**
     * One submission per old payment status, plus free submissions with and without an amount.
     */
    private function seedEveryOldStatus(bool $withPaymentTimestamps): void
    {
        $this->connection->insert('fw_form', [
            'uuid' => 'form',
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
     * @return array<string, mixed>
     */
    private function column(string $sql): array
    {
        /** @var array<string, mixed> $pairs */
        $pairs = $this->connection->fetchAllKeyValue($sql);

        return $pairs;
    }
}
