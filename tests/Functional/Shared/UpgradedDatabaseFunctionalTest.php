<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\MySqlTestKernel;
use Yiggle\Hive\Tests\Support\Migration\MigrationDatabase;
use Yiggle\Hive\Tests\Support\Submission\WebsiteFlowWalker;

/**
 * A v0.5.0 host after the upgrade: every form opens and saves unchanged in the admin, takes a new
 * submission on the website, and the submissions, payments, mails and webhook attempts from before stay as they were.
 *
 * Runs only with HIVE_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
final class UpgradedDatabaseFunctionalTest extends FunctionalTestCase
{
    private const string ROUND_TRIP = __DIR__ . '/../../Fixtures/RoundTrip';

    private const string PAID_STEP = '0192e7a0-0000-7000-8000-0000000f0001';

    private const array HISTORY = ['hive_submission', 'hive_submission_payment', 'hive_sent_notifications', 'hive_webhook_attempts'];

    private const array UNTOUCHED_BY_SAVING = ['hive_steps', 'hive_step_fields', 'hive_fields', ...self::HISTORY];

    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set HIVE_TEST_MYSQL_URL to run the upgrade tests.');
        }

        parent::setUp();
        $this->client->disableReboot();
    }

    public function testEveryFormSavesUnchangedInTheAdmin(): void
    {
        $untouched = self::jsonByContent(MigrationDatabase::rows($this->connection(), self::UNTOUCHED_BY_SAVING));

        foreach ($this->formIds(trashed: false) as $id) {
            $before = $this->adminForm($id);
            $this->client->request('PUT', '/admin/api/hive/forms/' . $id, server: [
                'CONTENT_TYPE' => 'application/json',
            ], content: json_encode($before, \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();

            $after = $this->adminForm($id);
            self::assertSame($before['revision'] + 1, $after['revision']);
            unset($before['revision'], $after['revision']);
            self::assertSame(self::sortedKeys($before), self::sortedKeys($after), 'The admin shows form ' . $id . ' differently after saving it unchanged.');
        }

        self::assertSame($untouched, self::jsonByContent(MigrationDatabase::rows($this->connection(), self::UNTOUCHED_BY_SAVING)));
    }

    public function testATrashedFormStaysOutOfTheAdminAndTheWebsite(): void
    {
        [$id] = $this->formIds(trashed: true);
        $this->expectLoggedErrors('/NotFoundHttpException/');

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->client->request('GET', '/_hive/form/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testEveryFormTakesANewSubmissionAndTheHistoryStaysIntact(): void
    {
        $history = MigrationDatabase::rows($this->connection(), self::HISTORY);
        // The fixtures gained questions after 0.5.0 that the forms saved by 0.5.0 do not have.
        $walker = new WebsiteFlowWalker($this->client, renderedFieldsOnly: true);

        foreach (glob(self::ROUND_TRIP . '/*.json') ?: [] as $file) {
            $fixture = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($fixture);
            /** @var array<string, array<string, mixed>> $answers */
            $answers = $fixture['answers'][0];
            $id = $this->formIdByTitle($fixture['form']['title']);

            self::assertStringEndsWith('/_hive/form/' . $id, $walker->complete($id, $answers), basename($file));
        }

        $checkout = $walker->complete($this->formIdByTitle('Paid event'), [
            self::PAID_STEP => [
                'name' => 'Katherine',
                'email' => 'katherine@example.test',
                'tickets' => 3,
            ],
        ]);
        $crawler = $this->client->request('GET', $checkout);
        $this->client->submit($crawler->selectButton('Paid')->form());
        self::assertResponseRedirects();

        $after = MigrationDatabase::rows($this->connection(), self::HISTORY);
        foreach ($history as $table => $rows) {
            self::assertSame($rows, array_values(array_filter($after[$table], static fn (array $row): bool => \in_array($row, $rows, true))), $table . ' rows changed.');
        }
        self::assertCount(\count($history['hive_submission']) + 5, $after['hive_submission']);
        self::assertSame(
            ['completed', 'completed', 4250 + 1500],
            $this->connection()->fetchNumeric(
                "SELECT s.status, p.status, p.amount_cents FROM hive_submission s JOIN hive_submission_payment p ON p.submission_uuid = s.uuid WHERE JSON_UNQUOTE(JSON_EXTRACT(s.data, '$.\"" . self::PAID_STEP . "\".name')) = 'Katherine'",
            ),
        );
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MySqlTestKernel::class;
    }

    #[\Override]
    protected function createSchema(): void
    {
        MigrationDatabase::dropAllTables($this->connection());
        MigrationDatabase::load($this->connection(), MigrationDatabase::V050);
        MigrationDatabase::upgrade($this->connection());
    }

    /**
     * @return array<string, mixed>&array{revision: int}
     */
    private function adminForm(string $id): array
    {
        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertResponseIsSuccessful();
        $form = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($form);
        self::assertIsInt($form['revision'] ?? null);

        /** @var array<string, mixed>&array{revision: int} $form */
        return $form;
    }

    /**
     * MariaDB stores JSON as the text it was written as, MySQL normalises it; a JSON column is compared by content.
     *
     * @param array<string, list<array<string, mixed>>> $tables
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private static function jsonByContent(array $tables): array
    {
        foreach ($tables as $table => $rows) {
            foreach ($rows as $index => $row) {
                foreach ($row as $column => $value) {
                    if (\is_string($value) && json_validate($value) && \in_array($value[0] ?? '', ['{', '['], true)) {
                        $tables[$table][$index][$column] = self::sortedKeys(json_decode($value, true));
                    }
                }
            }
        }

        return $tables;
    }

    /**
     * The key order of a JSON object means nothing; lists keep their order.
     */
    private static function sortedKeys(mixed $value): mixed
    {
        if (! \is_array($value)) {
            return $value;
        }
        $value = array_map(self::sortedKeys(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private function connection(): Connection
    {
        return $this->em->getConnection();
    }

    /**
     * @return list<string>
     */
    private function formIds(bool $trashed): array
    {
        /** @var list<string> */
        return $this->connection()->fetchFirstColumn(
            'SELECT uuid FROM hive_forms WHERE trashed_at IS ' . ($trashed ? 'NOT NULL' : 'NULL') . ' ORDER BY title',
        );
    }

    private function formIdByTitle(mixed $title): string
    {
        $id = $this->connection()->fetchOne('SELECT uuid FROM hive_forms WHERE title = ?', [$title]);
        self::assertIsString($id, \sprintf('No form "%s" in the v0.5.0 database.', \is_string($title) ? $title : ''));

        return $id;
    }
}
