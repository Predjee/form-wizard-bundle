<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Two visitors take the last place of a form at the same moment (FW-967): the form row lock of
 * DoctrineCapacityCounter::exclusively lets the second count only after the first has taken it.
 */
final class CapacityLockMySqlTest extends MySqlConcurrencyTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Concurrency/take-place.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->em->persist(new WizardForm('form')->setTitle('Last place'));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsTakesTheLastPlace(): void
    {
        $results = ParallelProcesses::run(self::VISITOR, [['form', 'visitor-a'], ['form', 'visitor-b']], ['taken', 'full']);

        self::assertSame(['full', 'taken'], $results);
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM hive_submission WHERE form_uuid = 'form'"));
    }
}
