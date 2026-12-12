<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Discount\Infrastructure\Doctrine;

use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Two visitors pay with the same single-use code at the same moment: both see the code as free, only one
 * holds it.
 */
final class DiscountCodeHoldMySqlTest extends MySqlConcurrencyTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Discount/hold-discount-code.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->em->persist(new DiscountCode()->changeCode('ONCE')->changeValue(10)->limitUses(1));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsHoldsTheCode(): void
    {
        $results = ParallelProcesses::run(self::VISITOR, [['ONCE', 'visitor-a'], ['ONCE', 'visitor-b']], ['held', 'refused']);

        self::assertSame(['held', 'refused'], $results);
        self::assertContains($this->connection->fetchOne("SELECT held_by FROM hive_discount_codes WHERE code = 'ONCE'"), ['visitor-a', 'visitor-b']);
    }
}
