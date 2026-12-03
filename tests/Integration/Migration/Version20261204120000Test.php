<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\SkipMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Migrations\Version20261204120000;

require_once __DIR__ . '/../../../migrations/Version20261204120000.php';

/**
 * The sent-mail log becomes two-phase and logs the admin mail on its own (FW-961).
 */
final class Version20261204120000Test extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE fw_sent_notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, sent_at DATETIME NOT NULL, type VARCHAR(40) NOT NULL, submission_uuid VARCHAR(36) NOT NULL, UNIQUE (submission_uuid, type))');
        $this->connection->insert('fw_sent_notifications', [
            'sent_at' => '2026-12-01 10:00:00',
            'type' => 'confirmation',
            'submission_uuid' => 'a',
        ]);
        $this->connection->insert('fw_sent_notifications', [
            'sent_at' => '2026-12-01 11:00:00',
            'type' => 'payment_failed',
            'submission_uuid' => 'b',
        ]);
    }

    public function testExistingConfirmationsCoverTheAdminMail(): void
    {
        $this->migrate();

        self::assertSame([
            'a admin_notification 2026-12-01 10:00:00 2026-12-01 10:00:00',
            'a confirmation 2026-12-01 10:00:00 2026-12-01 10:00:00',
            'b payment_failed 2026-12-01 11:00:00 2026-12-01 11:00:00',
        ], $this->entries());
    }

    public function testAClaimCanBeLoggedBeforeItIsSent(): void
    {
        $this->migrate();

        $this->connection->insert('fw_sent_notifications', [
            'claimed_at' => '2026-12-02 09:00:00',
            'type' => 'confirmation',
            'submission_uuid' => 'c',
        ]);

        self::assertContains('c confirmation 2026-12-02 09:00:00 -', $this->entries());
    }

    public function testRunningTwiceIsSkipped(): void
    {
        $this->migrate();

        $this->expectException(SkipMigration::class);
        $this->migrate();
    }

    public function testRollingBackRestoresTheSentLog(): void
    {
        $this->migrate();
        $this->connection->insert('fw_sent_notifications', [
            'claimed_at' => '2026-12-02 09:00:00',
            'type' => 'confirmation',
            'submission_uuid' => 'c',
        ]);

        $migration = new Version20261204120000($this->connection, new NullLogger());
        $migration->down($this->connection->createSchemaManager()->introspectSchema());
        $this->execute($migration);

        self::assertSame([
            [
                'submission_uuid' => 'a',
                'type' => 'confirmation',
                'sent_at' => '2026-12-01 10:00:00',
            ],
            [
                'submission_uuid' => 'b',
                'type' => 'payment_failed',
                'sent_at' => '2026-12-01 11:00:00',
            ],
        ], $this->connection->fetchAllAssociative('SELECT submission_uuid, type, sent_at FROM fw_sent_notifications ORDER BY submission_uuid'));
    }

    private function migrate(): void
    {
        $migration = new Version20261204120000($this->connection, new NullLogger());
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        $this->execute($migration);
    }

    private function execute(Version20261204120000 $migration): void
    {
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    /**
     * @return list<string>
     */
    private function entries(): array
    {
        /** @var list<array{submission_uuid: string, type: string, claimed_at: string, sent_at: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT submission_uuid, type, claimed_at, sent_at FROM fw_sent_notifications ORDER BY submission_uuid, type');

        return array_map(static fn (array $row): string => \sprintf('%s %s %s %s', $row['submission_uuid'], $row['type'], $row['claimed_at'], $row['sent_at'] ?? '-'), $rows);
    }
}
