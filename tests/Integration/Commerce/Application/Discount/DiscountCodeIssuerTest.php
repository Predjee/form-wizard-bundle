<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Application\Discount;

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeIssuer;
use Yiggle\FormWizardBundle\Commerce\Domain\Discount\DiscountCodeGenerator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

final class DiscountCodeIssuerTest extends IntegrationTestCase
{
    private DiscountCodeRepository $codes;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $this->codes = new DiscountCodeRepository($registry);
    }

    public function testThousandCodesAreStoredDistinctInOneSave(): void
    {
        $this->em->persist(new DiscountCode()->setCode('SPRING'));
        $series = new DiscountCodeSeries()->setName('Members')->setCodeFormat('mem-', 10);
        $this->em->persist($series);

        $issued = new DiscountCodeIssuer($this->codes)->issue($series, 1000);
        $this->em->flush();
        $this->em->clear();

        $stored = $this->em->getConnection()->fetchFirstColumn('SELECT code FROM fw_discount_codes WHERE series_uuid = ?', [$series->getUuid()]);
        self::assertCount(1000, $issued);
        self::assertCount(1000, array_unique($stored));
        self::assertNotContains('SPRING', $stored);
        foreach ($stored as $code) {
            self::assertMatchesRegularExpression('/^MEM-[' . DiscountCodeGenerator::ALPHABET . ']{10}$/', (string) $code);
        }
        self::assertSame(1, $this->codes->findByCode((string) $stored[0])?->getMaxUses());
    }

    public function testClashWithAnExistingCodeIsDrawnAgain(): void
    {
        $this->em->persist(new DiscountCode()->setCode('TAKEN'));
        $this->em->flush();
        $series = new DiscountCodeSeries();
        $this->em->persist($series);
        $draws = new \ArrayIterator(['TAKEN', 'FREE']);
        $generator = new readonly class($draws) {
            /**
             * @param \ArrayIterator<int, string> $draws
             */
            public function __construct(
                private \ArrayIterator $draws,
            ) {
            }

            public function next(): string
            {
                $code = (string) $this->draws->current();
                $this->draws->next();

                return $code;
            }
        };

        $issued = new DiscountCodeIssuer($this->codes, draw: $generator->next(...))->issue($series, 1);

        self::assertSame(['FREE'], array_map(static fn (DiscountCode $code): string => $code->getCode(), $issued));
    }

    public function testCountBelowOneIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DiscountCodeIssuer($this->codes)->issue(new DiscountCodeSeries(), 0);
    }
}
