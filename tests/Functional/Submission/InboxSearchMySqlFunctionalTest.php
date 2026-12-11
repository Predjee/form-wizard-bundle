<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Yiggle\Hive\Submission\Application\Search\AnswerSearchText;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\MySqlTestKernel;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;
use Yiggle\Hive\Tests\Support\Submission\SearchableInbox;

/**
 * Inbox search on a real MySQL or MariaDB database, whose collation decides how LIKE compares letters with accents;
 * SQLite, used by the other functional tests, would hide that.
 *
 * Runs only with HIVE_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
final class InboxSearchMySqlFunctionalTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set HIVE_TEST_MYSQL_URL to run the MySQL search test.');
        }

        parent::setUp();

        $searchText = self::getContainer()->get(AnswerSearchText::class);
        self::assertInstanceOf(AnswerSearchText::class, $searchText);
        SearchableInbox::create($this->em, $searchText);
    }

    #[DataProviderExternal(SearchableInbox::class, 'searches')]
    public function testSearchIgnoresCaseAndFindsLettersWithAccents(string $search, int $found): void
    {
        $this->client->request('GET', '/admin/api/hive/forms/' . SearchableInbox::FORM . '/submissions', [
            'search' => $search,
        ]);

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame($found, $body['total'] ?? null, $search);
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MySqlTestKernel::class;
    }

    #[\Override]
    protected function createSchema(): void
    {
        $connection = $this->connection();
        MigrationDatabase::dropAllTables($connection);
        MigrationDatabase::baseline($connection);
        MigrationDatabase::upgrade($connection);
    }

    private function connection(): Connection
    {
        return $this->em->getConnection();
    }
}
