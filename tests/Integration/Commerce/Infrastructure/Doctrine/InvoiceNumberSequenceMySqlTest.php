<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Parallel payments take invoice numbers at the same moment (FW-989): no number is shared or skipped, also when some
 * transactions roll back.
 */
final class InvoiceNumberSequenceMySqlTest extends MySqlConcurrencyTestCase
{
    private const string PAYMENTS = __DIR__ . '/../../../../Support/Concurrency/take-invoice-numbers.php';

    private const int PROCESSES = 4;

    private const int NUMBERS_PER_PROCESS = 20;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->connection->executeStatement('CREATE TABLE fw_test_invoice_number_probe (number INT NOT NULL, process VARCHAR(10) NOT NULL)');
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS fw_test_invoice_number_probe');
        }

        parent::tearDown();
    }

    public function testParallelPaymentsNeverShareOrSkipANumber(): void
    {
        $arguments = array_map(static fn (int $process): array => ['p' . $process, (string) self::NUMBERS_PER_PROCESS], range(1, self::PROCESSES));

        $results = ParallelProcesses::run(self::PAYMENTS, $arguments, ['done']);

        self::assertSame(array_fill(0, self::PROCESSES, 'done'), $results);
        $committed = self::PROCESSES * self::NUMBERS_PER_PROCESS * 4 / 5;
        $numbers = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT number FROM fw_test_invoice_number_probe ORDER BY number'));
        self::assertSame(range(1, $committed), $numbers);
        self::assertSame($committed, (int) $this->connection->fetchOne("SELECT last_number FROM fw_invoice_sequences WHERE series = 'default' AND number_year = 2027"));
    }
}
