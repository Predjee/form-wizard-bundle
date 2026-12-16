<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;

/**
 * The second visitor counts only after the first has taken the place.
 */
final class CapacityLockMySqlTest extends MySqlConcurrencyTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Concurrency/take-place.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->em->persist(new Form('form')->rename('Last place'));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsTakesTheLastPlace(): void
    {
        $results = ParallelProcesses::run(self::VISITOR, [['form', 'visitor-a'], ['form', 'visitor-b']], ['taken', 'full']);

        self::assertSame(['full', 'taken'], $results);
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM hive_submission WHERE form_uuid = 'form'"));
    }
}
