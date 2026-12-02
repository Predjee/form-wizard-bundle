<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;
use Yiggle\FormWizardBundle\Tests\Support\Migration\MigrationDatabase;
use Yiggle\FormWizardBundle\Tests\Support\Submission\WebsiteWizardWalker;

/**
 * A v0.5.0 host after the upgrade (FW-920): every form opens and saves unchanged in the admin, takes a new
 * submission on the website, and the submissions, payments, mails and webhook attempts from before stay as they were.
 *
 * Runs only with FW_TEST_MYSQL_URL, see MySqlMigrationTest.
 */
final class UpgradedDatabaseFunctionalTest extends FunctionalTestCase
{
    private const string ROUND_TRIP = __DIR__ . '/../../Fixtures/RoundTrip';

    private const string PAID_STEP = '0192e7a0-0000-7000-8000-0000000f0001';

    private const array HISTORY = ['fw_submission', 'fw_submission_payment', 'fw_sent_notifications', 'fw_webhook_attempts'];

    protected function setUp(): void
    {
        if (MigrationDatabase::url() === null) {
            self::markTestSkipped('Set FW_TEST_MYSQL_URL to run the upgrade tests.');
        }

        parent::setUp();
        $this->client->disableReboot();
    }

    public function testEveryFormSavesUnchangedInTheAdmin(): void
    {
        $before = MigrationDatabase::rows($this->connection(), MigrationDatabase::bundleTables($this->connection()));

        foreach ($this->formIds(trashed: false) as $id) {
            $this->client->request('GET', '/admin/api/fw/forms/' . $id);
            self::assertResponseIsSuccessful();
            $this->client->request('PUT', '/admin/api/fw/forms/' . $id, server: [
                'CONTENT_TYPE' => 'application/json',
            ], content: (string) $this->client->getResponse()->getContent());
            self::assertResponseIsSuccessful();
        }

        self::assertSame($before, MigrationDatabase::rows($this->connection(), MigrationDatabase::bundleTables($this->connection())));
    }

    public function testATrashedFormStaysOutOfTheAdminAndTheWebsite(): void
    {
        [$id] = $this->formIds(trashed: true);
        $this->expectOutputRegex('/NotFoundHttpException/');

        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->client->request('GET', '/_wizard/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testEveryFormTakesANewSubmissionAndTheHistoryStaysIntact(): void
    {
        $history = MigrationDatabase::rows($this->connection(), self::HISTORY);
        $walker = new WebsiteWizardWalker($this->client);

        foreach (glob(self::ROUND_TRIP . '/*.json') ?: [] as $file) {
            $fixture = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($fixture);
            /** @var array<string, array<string, mixed>> $answers */
            $answers = $fixture['answers'][0];
            $id = $this->formIdByTitle($fixture['form']['title']);

            self::assertStringEndsWith('/_wizard/' . $id, $walker->complete($id, $answers), basename($file));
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
        self::assertCount(\count($history['fw_submission']) + 5, $after['fw_submission']);
        self::assertSame(
            ['completed', 'completed', 4250 + 1500],
            $this->connection()->fetchNumeric(
                "SELECT s.status, p.status, p.amount_cents FROM fw_submission s JOIN fw_submission_payment p ON p.submission_uuid = s.uuid WHERE JSON_UNQUOTE(JSON_EXTRACT(s.data, '$.\"" . self::PAID_STEP . "\".name')) = 'Katherine'",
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
            'SELECT uuid FROM fw_forms WHERE trashed_at IS ' . ($trashed ? 'NOT NULL' : 'NULL') . ' ORDER BY title',
        );
    }

    private function formIdByTitle(mixed $title): string
    {
        $id = $this->connection()->fetchOne('SELECT uuid FROM fw_forms WHERE title = ?', [$title]);
        self::assertIsString($id, \sprintf('No form "%s" in the v0.5.0 database.', \is_string($title) ? $title : ''));

        return $id;
    }
}
