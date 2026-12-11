<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\MySqlTestKernel;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;

/**
 * Inbox search against the JSON column of a real MySQL or MariaDB database, where LIKE compares binary; SQLite, used by
 * the other functional tests, ignores case and would hide that.
 *
 * Runs only with HIVE_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
final class InboxSearchMySqlFunctionalTest extends FunctionalTestCase
{
    private const string FORM = 'search-form';

    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set HIVE_TEST_MYSQL_URL to run the MySQL search test.');
        }

        parent::setUp();

        $form = new Form(self::FORM);
        $form->rename('Search');
        $this->em->persist($form);
        foreach ([
            'Daniëlle Jansen' => 'daniëlle@example.test',
            'Piet de Vries' => 'piet@example.test',
        ] as $name => $email) {
            $submission = new Submission($form, md5($email));
            $submission->recordAnswers([
                'step' => [
                    'name' => $name,
                    'email' => $email,
                ],
            ]);
            $this->em->persist($submission);
        }
        $split = new Submission($form, 'split-name');
        $split->recordAnswers([
            'step' => [
                'firstname' => 'Anna',
                'lastname' => 'de Vries',
            ],
        ]);
        $this->em->persist($split);
        $this->em->flush();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function searches(): iterable
    {
        yield 'same case' => ['Jansen'];
        yield 'lower case' => ['jansen'];
        yield 'upper case' => ['JANSEN'];
        yield 'letter with diaeresis' => ['daniëlle'];
        yield 'letter with diaeresis, upper case' => ['DANIËLLE'];
        yield 'first and last name stored apart' => ['Anna de Vries'];
        yield 'words in another order' => ['vries anna'];
    }

    #[DataProvider('searches')]
    public function testSearchIgnoresCaseAndFindsLettersWithAccents(string $search): void
    {
        $this->client->request('GET', '/admin/api/hive/forms/' . self::FORM . '/submissions', [
            'search' => $search,
        ]);

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(1, $body['total'] ?? null, $search);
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
