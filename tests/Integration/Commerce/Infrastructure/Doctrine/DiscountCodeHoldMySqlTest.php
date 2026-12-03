<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Two visitors pay with the same single-use code at the same moment (FW-957): both see the code as free, only one
 * holds it.
 */
final class DiscountCodeHoldMySqlTest extends MySqlConcurrencyTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Commerce/hold-discount-code.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->em->persist(new DiscountCode()->setCode('ONCE')->setValue(10)->setMaxUses(1));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsHoldsTheCode(): void
    {
        $results = ParallelProcesses::run(self::VISITOR, [['ONCE', 'visitor-a'], ['ONCE', 'visitor-b']], ['held', 'refused']);

        self::assertSame(['held', 'refused'], $results);
        self::assertContains($this->connection->fetchOne("SELECT held_by FROM fw_discount_codes WHERE code = 'ONCE'"), ['visitor-a', 'visitor-b']);
    }
}
