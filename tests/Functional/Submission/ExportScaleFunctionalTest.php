<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\Uid\Uuid;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Shared\QueryCounter;

/**
 * The export reads submissions in batches of 200 and looks up their payments, orders and invoices once per batch, so neither
 * the number of queries per batch nor memory grows with the number of submissions.
 */
final class ExportScaleFunctionalTest extends FunctionalTestCase
{
    private const string FORM = 'export-scale-form';

    private const string STEP = 'export-scale-step';

    private const int SUBMISSIONS = 5000;

    private const int BATCH = 200;

    private const int FIXED_QUERIES = 10;

    /**
     * Submissions, their latest payment statuses, their orders and their invoices.
     */
    private const int QUERIES_PER_BATCH = 4;

    private const int MEMORY_BUDGET = 32 * 1024 * 1024;

    public function testFiveThousandPaidSubmissionsExportWithinQueryAndMemoryBudget(): void
    {
        $this->client->disableReboot();
        $this->paidForm();
        $this->paidSubmissions();
        $this->em->clear();

        QueryCounter::reset();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage();

        $this->client->request('GET', '/admin/api/hive/forms/' . self::FORM . '/submissions.csv');

        $peak = memory_get_peak_usage() - $baseline;
        self::assertResponseIsSuccessful();

        $batches = intdiv(self::SUBMISSIONS, self::BATCH) + 1;
        self::assertLessThanOrEqual(self::QUERIES_PER_BATCH * $batches + self::FIXED_QUERIES, QueryCounter::count());
        self::assertLessThan(self::MEMORY_BUDGET, $peak, \sprintf('The export used %.1f MB.', $peak / 1048576));
        self::assertSame([], $this->managedSubmissions(), 'Every exported batch is detached.');

        $lines = array_slice(explode("\n", trim(ltrim((string) $this->client->getInternalResponse()->getContent(), "\xEF\xBB\xBF"))), 1);
        self::assertCount(self::SUBMISSIONS, $lines);
        $references = array_map(static fn (string $line): string => str_getcsv($line, ';', escape: '\\')[1] ?? '', $lines);
        self::assertCount(self::SUBMISSIONS, array_unique($references), 'Ties on the creation time neither repeat nor skip a submission.');
        foreach ($lines as $line) {
            self::assertStringContainsString(';Paid;', $line, 'The latest payment of each submission is shown.');
        }
    }

    private function paidForm(): void
    {
        $form = new Form(self::FORM);
        $form->rename('Export scale');
        $step = new Step(self::STEP);
        $step->retitle('Step');
        $form->addStep($step);

        $name = new Field('export-scale-name');
        $name->rename('name');
        $name->relabel('Name');
        $name->changeType('text');
        $step->addStepField(new StepField($step, $name, 'export-scale-name-sf'));

        $this->em->persist($name);
        $this->em->persist($form);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS, fixedAmount: '10.00')));
        $this->em->flush();
    }

    /**
     * Inserted with plain SQL to keep the test fast. Seven submissions share each second, so batch boundaries fall
     * inside a tie. Every submission has a failed attempt followed by a paid one.
     */
    private function paidSubmissions(): void
    {
        $connection = $this->em->getConnection();
        $start = new \DateTimeImmutable('2026-01-01 00:00:00');

        $connection->transactional(static function () use ($connection, $start): void {
            for ($i = 0; $i < self::SUBMISSIONS; ++$i) {
                $uuid = Uuid::v4()->toRfc4122();
                $createdAt = $start->modify(\sprintf('+%d seconds', intdiv($i, 7)));
                $connection->insert('hive_submission', [
                    'uuid' => $uuid,
                    'form_uuid' => self::FORM,
                    'reference' => \sprintf('TEST-%04d', $i),
                    'data' => json_encode([
                        self::STEP => [
                            'name' => 'Participant ' . $i,
                        ],
                    ], \JSON_THROW_ON_ERROR),
                    'created_at' => $createdAt->format('Y-m-d H:i:s'),
                    'status' => SubmissionStatus::Completed->value,
                    'total_amount_cents' => 1000,
                    'currency' => 'EUR',
                    'search_text' => '',
                    'answer_keys' => '',
                ]);
                foreach ([PaymentStatus::Failed, PaymentStatus::Completed] as $attempt => $status) {
                    $connection->insert('hive_submission_payment', [
                        'id' => Uuid::v4()->toRfc4122(),
                        'submission_uuid' => $uuid,
                        'amount_cents' => 1000,
                        'currency' => 'EUR',
                        'provider' => FakePaymentProvider::ALIAS,
                        'status' => $status->value,
                        'created_at' => $createdAt->modify(\sprintf('+%d minutes', $attempt))->format('Y-m-d H:i:s'),
                    ]);
                }
            }
        });
    }

    /**
     * @return list<object>
     */
    private function managedSubmissions(): array
    {
        $map = $this->em->getUnitOfWork()->getIdentityMap();

        return array_values(array_merge(...array_values(array_filter(
            $map,
            static fn (string $class): bool => str_contains($class, 'Submission'),
            \ARRAY_FILTER_USE_KEY,
        ))));
    }
}
