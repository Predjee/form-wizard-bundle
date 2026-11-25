<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

final class DiscountCodeRepositoryTest extends IntegrationTestCase
{
    private DiscountCodeRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $this->repository = new DiscountCodeRepository($registry);
    }

    public function testFindsCodesCaseInsensitively(): void
    {
        $this->store(new DiscountCode()->setCode('SPRING'));

        self::assertSame('SPRING', $this->repository->findByCode(' spring ')?->getCode());
        self::assertNull($this->repository->findByCode('   '));
        self::assertNull($this->repository->findByCode('AUTUMN'));
    }

    public function testRecordUseStopsAtTheMaximum(): void
    {
        $this->store(new DiscountCode()->setCode('ONCE')->setMaxUses(1));

        self::assertTrue($this->repository->recordUse('once'));
        // The second payment for the last use finds no row left to update.
        self::assertFalse($this->repository->recordUse('ONCE'));
        self::assertSame(1, $this->uses('ONCE'));
    }

    public function testRecordUseWithoutMaximumKeepsCounting(): void
    {
        $this->store(new DiscountCode()->setCode('OPEN'));

        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($this->repository->recordUse('OPEN'));
        }
        self::assertSame(3, $this->uses('OPEN'));
    }

    public function testRecordUseOfUnknownCodeFails(): void
    {
        self::assertFalse($this->repository->recordUse('NOPE'));
    }

    private function store(DiscountCode $code): void
    {
        $this->em->persist($code);
        $this->em->flush();
        $this->em->clear();
    }

    private function uses(string $code): int
    {
        $this->em->clear();

        return (int) $this->repository->findByCode($code)?->getUses();
    }
}
